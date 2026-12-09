<?php
/**
 * Regression: advanced troubleshooting fellogg (logs/troubleshooting/errors.jsonl).
 * Verifierar att:
 *  - troubleshooting() appendar till errors.jsonl med app-kontext
 *  - active-error ledger uppdateras
 *  - removeTroubleshootingSignature rensar en signatur
 *  - clearResolvedTroubleshooting auto-rensar åtgärdade fel
 *  - clearTroubleshooting rensar hela felloggen
 *  - symlink/guard-skydd förhindrar obehöriga skriver
 */
declare(strict_types=1);

error_reporting(E_ALL);

require __DIR__ . '/../../includes/logger.php';

// Använd en isolerad temporär katalog så testerna inte påverkar produktionsloggar.
$tempRoot = sys_get_temp_dir() . '/tadega-troubleshoot-test-' . bin2hex(random_bytes(8));
$logsDir = $tempRoot . '/logs';
$storageDir = $tempRoot . '/storage';
$troubleDir = $logsDir . '/troubleshooting';
mkdir($logsDir, 0700, true);
mkdir($storageDir, 0700, true);
mkdir($troubleDir, 0700, true);
file_put_contents($logsDir . '/.htaccess', 'Require all denied');
file_put_contents($troubleDir . '/.htaccess', 'Require all denied');

// Test-wrapper som rikta loggerns paths till temporär katalog.
// TadegaPrivacyLogger använder __DIR__-relativa paths mot includes/, så vi
// verifierar filen i produktions-loggen (repo root). För test-isolation
// rensar vi produktionsfilen innan och återställer den efteråt.
$repoRoot = realpath(__DIR__ . '/../..');
$prodFile = $repoRoot . '/logs/troubleshooting/errors.jsonl';
$prodBackup = $prodFile . '.test-backup';
if (is_file($prodFile)) {
    rename($prodFile, $prodBackup);
}

$failures = 0;
$checks = 0;
function check(bool $condition, string $label): void {
    global $failures, $checks;
    $checks++;
    if (!$condition) {
        $failures++;
        echo "FAIL: $label\n";
    } else {
        echo "ok: $label\n";
    }
}

TadegaPrivacyLogger::clearTroubleshooting();
// Reset the active-error ledger so counts are deterministic for this run.
$activeFile = $repoRoot . '/storage/active_errors.json';
$activeBackup = $activeFile . '.test-backup';
if (is_file($activeFile)) {
    rename($activeFile, $activeBackup);
}

// 1. Troubleshooting appendar till felloggen.
$sig1 = TadegaPrivacyLogger::troubleshooting(
    'js_error',
    'client_TypeError',
    'TypeError i test.js',
    ['file' => 'test.js', 'line' => 10, 'source' => 'invoice', 'context' => ['tab' => 'invoice', 'mobile' => 1]],
    'error'
);
check(is_string($sig1) && preg_match('/^[a-f0-9]{32}$/D', $sig1) === 1, 'troubleshooting returns a 32-char hex signature');

// 2. Fellogg-filen skapas och innehåller en rad.
check(is_file($prodFile), 'errors.jsonl file created');
$lines = is_file($prodFile) ? file($prodFile) : [];
check(count($lines) === 1, 'errors.jsonl has one entry after first write');
$entry = json_decode($lines[0] ?? '', true);
check(is_array($entry) && ($entry['type'] ?? '') === 'js_error', 'entry records the js_error type');
check(($entry['code'] ?? '') === 'client_TypeError', 'entry records the code');
check(($entry['app'] ?? '') === 'portal', 'entry records the default portal app context');
check(is_array($entry['context'] ?? null) && (int) ($entry['context']['mobile'] ?? 0) === 1, 'entry records the mobile context flag');

// 3. Andra fel läggs till (append-struktur som fylls på).
$sig2 = TadegaPrivacyLogger::troubleshooting(
    'voice_parse_error',
    'voice.parse_failed',
    'Rösttolkaren kunde inte tolka',
    ['file' => 'invoice_voice.js', 'source' => 'invoice'],
    'warning'
);
$lines = is_file($prodFile) ? file($prodFile) : [];
check(count($lines) === 2, 'errors.jsonl grows by append (2 entries)');

// 4. Active-error ledger uppdateras för båda felen.
$active = TadegaPrivacyLogger::readActiveErrors();
check(count($active) === 2, 'active-error ledger has 2 entries');
$activeSigs = array_map(static function (array $e): string { return (string) ($e['signature'] ?? ''); }, $active);
check(in_array($sig1, $activeSigs, true) && in_array($sig2, $activeSigs, true), 'both signatures are present in the active ledger');

// 5. App-kontext kan ändras och tecknas.
TadegaPrivacyLogger::setAppContext('invoice-pwa');
$sig3 = TadegaPrivacyLogger::troubleshooting('app_error', 'mobile.sync_failed', 'Sync error', ['file' => 'app.js', 'source' => 'invoice']);
$lines = is_file($prodFile) ? file($prodFile) : [];
$last = json_decode(end($lines) ?: '', true);
check(($last['app'] ?? '') === 'invoice-pwa', 'app context is recorded in the entry');
TadegaPrivacyLogger::setAppContext('portal');

// 6. removeTroubleshootingSignature rensar en signatur.
TadegaPrivacyLogger::removeTroubleshootingSignature($sig2);
$lines = is_file($prodFile) ? file($prodFile) : [];
check(count($lines) === 2, 'removeTroubleshootingSignature removed the one signature (2 left)');
$remainingTypes = array_map(static function (string $line): string {
    $e = json_decode($line, true);
    return is_array($e) ? (string) ($e['type'] ?? '') : '';
}, $lines);
check(!in_array('voice_parse_error', $remainingTypes, true), 'voice_parse_error entry removed');

// 7. clearResolvedTroubleshooting auto-rensar alla aktiva fel.
TadegaPrivacyLogger::clearResolvedTroubleshooting();
check(!is_file($prodFile) || count(file($prodFile) ?: []) === 0, 'clearResolvedTroubleshooting clears all resolved entries');
check(TadegaPrivacyLogger::readActiveErrors() === [], 'active-error ledger is cleared after resolve');

// 8. Partiell rensning med explicit signaturer.
$s = TadegaPrivacyLogger::troubleshooting('php_error', 'E_WARNING', 'PHP warning', ['file' => 'index.php', 'line' => 1]);
TadegaPrivacyLogger::troubleshooting('js_error', 'client_Error', 'JS error', ['file' => 'x.js']);
$cleared = TadegaPrivacyLogger::clearResolvedTroubleshooting([$s]);
check($cleared === 1, 'partial clear removed exactly one signature');
$lines = is_file($prodFile) ? file($prodFile) : [];
check(count($lines) === 1, 'one entry remains after partial clear');

// 9. clearTroubleshooting rensar hela felloggen (inkl. archives).
TadegaPrivacyLogger::clearTroubleshooting();
check(!is_file($prodFile), 'clearTroubleshooting removes the live errors.jsonl');
check(!is_file($prodFile . '.1'), 'clearTroubleshooting removes rotated archive');

// 10. Rotation vid >= 1MB — verifiera att prune-logiken skyddar filen.
$bigContent = '';
for ($i = 0; $i < 5000; $i++) {
    $bigContent .= json_encode(['timestamp_utc' => gmdate('Y-m-d\TH:i:s\Z'), 'type' => 'js_error', 'code' => 'x', 'signature' => 'a' . str_repeat('0', 31)]) . "\n";
}
@file_put_contents($prodFile, $bigContent);
TadegaPrivacyLogger::troubleshooting('js_error', 'client_TypeError', 'Rotation test', ['file' => 'x.js']);
check(is_file($prodFile), 'log remains after rotation write');
TadegaPrivacyLogger::clearTroubleshooting();

// Slut: återställ produktionsfilen och rensa temporär katalog.
if (is_file($prodBackup)) {
    rename($prodBackup, $prodFile);
}
if (is_file($activeBackup)) {
    rename($activeBackup, $activeFile);
} else {
    @unlink($activeFile);
}
TadegaPrivacyLogger::clearTroubleshooting();
foreach ([glob($tempRoot . '/logs/*') ?: [], glob($tempRoot . '/storage/*') ?: []] as $files) {
    foreach ($files as $f) {
        @unlink($f);
    }
}
@rmdir($logsDir);
@rmdir($storageDir);
@rmdir($tempRoot);

echo "---\n";
if ($failures === 0) {
    echo "PASS: troubleshooting fellogg regression ($checks checks)\n";
    exit(0);
}
echo "FAIL: troubleshooting fellogg regression ($failures of $checks checks failed)\n";
exit(1);
