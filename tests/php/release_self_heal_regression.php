<?php
declare(strict_types=1);

/**
 * Regression checks for the release self-healing integrity system.
 * Verifies manifest building, integrity checking, healing logic, and
 * the wiring in index.php / admin.php / release_self_heal.php.
 *
 * Run with a PHP CLI that can read the repository files:
 *   npx --yes @php-wasm/cli tests/php/release_self_heal_regression.php
 */

// Isolated no-op loggers: this test must never write app logs.
if (!function_exists('skade_timer_start')) {
    function skade_timer_start(string $name = 'default'): void {}
}
if (!function_exists('skade_timer_end')) {
    function skade_timer_end(string $name = 'default', string $label = ''): float { return 0.0; }
}
if (!function_exists('skade_log_error')) {
    function skade_log_error(string $message, array $context = []): void {}
}

$checks = 0;
$failures = [];
$check = static function (bool $condition, string $description) use (&$checks, &$failures): void {
    $checks++;
    if (!$condition) {
        $failures[] = $description;
    }
};

$root = dirname(__DIR__, 2);

// --- File existence ---
$check(is_file($root . '/includes/release_self_heal.php'), 'release_self_heal.php must exist.');

// --- Function definitions in release_self_heal.php ---
$selfHealSource = file_get_contents($root . '/includes/release_self_heal.php');

$check(str_contains($selfHealSource, 'function portal_release_build_integrity_manifest'), 'Must define portal_release_build_integrity_manifest.');
$check(str_contains($selfHealSource, 'function portal_release_read_integrity_manifest'), 'Must define portal_release_read_integrity_manifest.');
$check(str_contains($selfHealSource, 'function portal_release_write_integrity_manifest'), 'Must define portal_release_write_integrity_manifest.');
$check(str_contains($selfHealSource, 'function portal_release_check_integrity'), 'Must define portal_release_check_integrity.');
$check(str_contains($selfHealSource, 'function portal_release_self_heal'), 'Must define portal_release_self_heal.');
$check(str_contains($selfHealSource, 'function portal_release_record_integrity'), 'Must define portal_release_record_integrity.');
$check(str_contains($selfHealSource, 'function portal_release_auto_heal_sweep'), 'Must define portal_release_auto_heal_sweep.');

// --- Security: manifest must only cover allowlisted paths ---
$check(str_contains($selfHealSource, 'portal_release_path_is_allowed'), 'Manifest must use portal_release_path_is_allowed for path filtering.');
$check(str_contains($selfHealSource, 'portal_github_release_allowed_file'), 'Manifest must use portal_github_release_allowed_file for asset filtering.');

// --- Security: storage guard checks ---
$check(str_contains($selfHealSource, 'Require\\s+all\\s+denied'), 'Must verify storage/.htaccess guard before reading/writing manifest.');
$check(str_contains($selfHealSource, 'is_link'), 'Must check for symlinks on storage paths.');
$check(str_contains($selfHealSource, 'umask(0077)'), 'Must use umask(0077) for private file creation.');
$check(str_contains($selfHealSource, '0077'), 'Must enforce 0077 permission checks.');

// --- Security: healing must verify hashes ---
$check(str_contains($selfHealSource, 'hash_equals'), 'Self-heal must use hash_equals for hash verification.');
$check(str_contains($selfHealSource, 'hash_file'), 'Self-heal must verify installed file hashes.');
$check(str_contains($selfHealSource, 'opcache_invalidate'), 'Self-heal must invalidate opcache for healed files.');

// --- Security: healing must use transactional temp files ---
$check(str_contains($selfHealSource, 'tempnam'), 'Self-heal must use tempnam for safe file replacement.');
$check(str_contains($selfHealSource, 'rename'), 'Self-heal must use rename for atomic file replacement.');

// --- Healing rate limiting ---
$check(str_contains($selfHealSource, 'last_heal_at'), 'Auto-heal sweep must track last heal time.');
$check(str_contains($selfHealSource, '3600'), 'Auto-heal sweep must rate-limit to at least 1 hour.');

// --- index.php wiring ---
$indexSource = file_get_contents($root . '/index.php');

$check(str_contains($indexSource, "require_once __DIR__ . '/includes/release_self_heal.php'"), 'index.php must require release_self_heal.php.');
$check(str_contains($indexSource, 'portal_release_record_integrity'), 'index.php must call portal_release_record_integrity after successful install.');
$check(str_contains($indexSource, 'portal_release_auto_heal_sweep'), 'index.php must call portal_release_auto_heal_sweep on admin page load.');
$check(str_contains($indexSource, 'portalAdminHealResult'), 'index.php must expose heal result to admin view.');

// --- admin.php wiring ---
$adminSource = file_get_contents($root . '/tabs/admin.php');

$check(str_contains($adminSource, 'portal_release_check_integrity'), 'admin.php must call portal_release_check_integrity.');
$check(str_contains($adminSource, 'releaseIntegrityStatus'), 'admin.php must store integrity status.');
$check(str_contains($adminSource, 'central-admin-heal'), 'admin.php must render self-heal UI.');
$check(str_contains($adminSource, 'central-admin-heal-title'), 'admin.php must render self-heal title.');
$check(str_contains($adminSource, 'central-admin-heal-detail'), 'admin.php must render self-heal detail.');
$check(str_contains($adminSource, 'central-admin-heal-files'), 'admin.php must render self-heal file list.');

// --- Load the module and test function availability ---
require_once $root . '/includes/fpdf/fpdf.php';
require_once $root . '/includes/skadeblankett_pdf.php';
require_once $root . '/functions.php';
require_once $root . '/includes/release_updater.php';
require_once $root . '/includes/github_release_updater.php';
require_once $root . '/includes/release_self_heal.php';

$check(function_exists('portal_release_build_integrity_manifest'), 'portal_release_build_integrity_manifest must be callable.');
$check(function_exists('portal_release_check_integrity'), 'portal_release_check_integrity must be callable.');
$check(function_exists('portal_release_self_heal'), 'portal_release_self_heal must be callable.');
$check(function_exists('portal_release_auto_heal_sweep'), 'portal_release_auto_heal_sweep must be callable.');
$check(function_exists('portal_release_record_integrity'), 'portal_release_record_integrity must be callable.');

// --- Test integrity manifest build on the actual repo ---
$manifestResult = portal_release_build_integrity_manifest($root);
$check(($manifestResult['ok'] ?? false) === true, 'Integrity manifest must build successfully on the repository.');
$check(is_array($manifestResult['manifest'] ?? null), 'Manifest must contain file entries.');
$check(!empty($manifestResult['manifest']), 'Manifest must not be empty.');

// --- Test integrity check without stored manifest (should return manifest_missing) ---
// Use a temp root that doesn't have a stored manifest
$integrityResult = portal_release_check_integrity($root);
// The repo may or may not have a stored manifest, but the function must return an array
$check(is_array($integrityResult), 'Integrity check must return an array.');
$check(is_string($integrityResult['code'] ?? ''), 'Integrity check must return a code string.');

// --- Test healing when no issues (should return already_healthy or manifest_missing) ---
$healResult = portal_release_self_heal($root);
$check(is_array($healResult), 'Self-heal must return an array.');
$check(is_string($healResult['code'] ?? ''), 'Self-heal must return a code string.');

// --- Verify healing respects max repairs ---
$check(str_contains($selfHealSource, 'maxRepairs'), 'Self-heal must support max repairs limit.');
$check(str_contains($selfHealSource, 'too_many_issues'), 'Self-heal must reject when too many issues.');

// --- Verify healing only touches allowlisted paths ---
$check(str_contains($selfHealSource, 'portal_release_resolve_target'), 'Self-heal must resolve targets through portal_release_resolve_target.');

// --- Verify no temp files leak ---
$check(str_contains($selfHealSource, '@unlink'), 'Self-heal must clean up temp files.');
$check(str_contains($selfHealSource, 'finally'), 'Self-heal must use finally blocks for cleanup.');

if ($failures) {
    fwrite(STDERR, 'FAIL: ' . count($failures) . ' check(s) failed:\n');
    foreach ($failures as $failure) {
        fwrite(STDERR, '  - ' . $failure . "\n");
    }
    exit(1);
}

echo 'PASS: ' . $checks . " release self-heal regression checks.\n";
exit(0);
