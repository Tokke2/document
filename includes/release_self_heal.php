<?php
declare(strict_types=1);

/**
 * Self-healing integrity monitor for the portal release system.
 *
 * After every successful install or manual check, a content manifest of all
 * allowlisted code files is stored privately under storage/. On each admin
 * page load (and hourly via the auto-status path) the installed files are
 * hashed and compared against the stored manifest. Any mismatch triggers an
 * automatic repair from the last known-good snapshot, with full logging.
 *
 * The manifest is written with 0600 permissions inside the web-denied storage
 * directory. Only allowlisted paths from portal_release_path_is_allowed() are
 * monitored — never storage/, pdf/, or any data directory.
 */

/**
 * Build a content manifest from the currently installed allowlisted files.
 * Returns a deterministic array sorted by path.
 */
function portal_release_build_integrity_manifest(string $root): array
{
    $realRoot = realpath($root);
    if ($realRoot === false || is_link($root)) {
        return ['ok' => false, 'code' => 'application_root_unavailable'];
    }

    // Collect all allowlisted code paths from the standard directories.
    $codePaths = [];
    $topLevelFiles = [
        'index.php',
        'functions.php',
        'pwa-protokoll.php',
        'pwa-underlag.php',
        'pwa-kalender.php',
        'skadeblankett-kund.php',
        'service-worker.js',
        'offline.html',
        'manifest.webmanifest',
        'manifest-protokoll.webmanifest',
        'manifest-underlag.webmanifest',
        'manifest-kalender.webmanifest',
        'manifest-skadeblankett.webmanifest',
        'favicon.ico',
        'browserconfig.xml',
    ];
    foreach ($topLevelFiles as $file) {
        if (portal_release_path_is_allowed($file)) {
            $codePaths[] = $file;
        }
    }

    // Walk includes/ and tabs/ for PHP files.
    $walkDirs = ['includes', 'tabs'];
    foreach ($walkDirs as $dir) {
        $dirPath = $realRoot . DIRECTORY_SEPARATOR . $dir;
        if (!is_dir($dirPath) || is_link($dirPath)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dirPath, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $fileInfo) {
            if (!$fileInfo->isFile() || is_link($fileInfo->getPathname())) {
                continue;
            }
            $relative = $dir . '/' . str_replace(DIRECTORY_SEPARATOR, '/', substr($fileInfo->getPathname(), strlen($dirPath) + 1));
            if (portal_release_path_is_allowed($relative)) {
                $codePaths[] = $relative;
            }
        }
    }

    // Walk assets/ for allowed asset types.
    $assetsDir = $realRoot . DIRECTORY_SEPARATOR . 'assets';
    if (is_dir($assetsDir) && !is_link($assetsDir)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($assetsDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $fileInfo) {
            if (!$fileInfo->isFile() || is_link($fileInfo->getPathname())) {
                continue;
            }
            $relative = 'assets/' . str_replace(DIRECTORY_SEPARATOR, '/', substr($fileInfo->getPathname(), strlen($assetsDir) + 1));
            if (portal_github_release_allowed_file($relative)) {
                $codePaths[] = $relative;
            }
        }
    }

    $codePaths = array_values(array_unique((function($a) { sort($a); return $a; })($codePaths)));

    $entries = [];
    $totalSize = 0;
    foreach ($codePaths as $path) {
        $resolved = portal_release_resolve_target($realRoot, $path);
        if (($resolved['ok'] ?? false) !== true) {
            continue;
        }
        $hash = @hash_file('sha256', $resolved['path']);
        if (!is_string($hash)) {
            $entries[$path] = null;
            continue;
        }
        $size = @filesize($resolved['path']);
        $entries[$path] = [
            'sha256' => $hash,
            'size' => is_int($size) ? $size : 0,
        ];
        $totalSize += $size;
    }

    return [
        'ok' => true,
        'code' => 'ok',
        'manifest' => $entries,
        'total_size' => $totalSize,
        'file_count' => count($entries),
    ];
}

/**
 * Read the stored integrity manifest. Returns null if missing or invalid.
 */
function portal_release_read_integrity_manifest(string $root): ?array
{
    $dir = $root . '/storage';
    $guard = $dir . '/.htaccess';
    $path = $dir . '/release_integrity_manifest.json';

    if (is_link($dir) || !is_dir($dir) || is_link($guard) || !is_file($guard)) {
        return null;
    }
    if (!preg_match('/^\s*(?:Require\s+all\s+denied|Deny\s+from\s+all)\b/im', (string)@file_get_contents($guard))) {
        return null;
    }
    if (is_link($path) || (int)@filesize($path) > 4096) {
        return null;
    }
    $data = json_decode((string)@file_get_contents($path), true);
    if (!is_array($data) || ($data['schema'] ?? null) !== 2 || !is_int($data['created_at'] ?? null)) {
        return null;
    }
    return $data;
}

/**
 * Write the integrity manifest privately with a lock.
 */
function portal_release_write_integrity_manifest(string $root, array $manifestData): bool
{
    $dir = $root . '/storage';
    $guard = $dir . '/.htaccess';
    $path = $dir . '/release_integrity_manifest.json';
    $guardPath = $path . '.guard.lock';

    if (is_link($dir) || !is_dir($dir) || is_link($guard) || !is_file($guard)) {
        return false;
    }
    if (!preg_match('/^\s*(?:Require\s+all\s+denied|Deny\s+from\s+all)\b/im', (string)@file_get_contents($guard))) {
        return false;
    }
    if (is_link($path) || is_link($path . '.lock') || is_link($guardPath)) {
        return false;
    }

    $mask = umask(0077);
    $lock = @fopen($guardPath, 'c');
    umask($mask);
    if (!is_resource($lock)) {
        return false;
    }
    @chmod($guardPath, 0600);
    if (!@flock($lock, LOCK_EX)) {
        fclose($lock);
        return false;
    }
    try {
        $data = [
            'schema' => 2,
            'created_at' => time(),
            'manifest' => $manifestData['manifest'],
        ];
        if (!function_exists('save_data') || !save_data($path, $data)) {
            return false;
        }
        $perms = @fileperms($path);
        if (!is_int($perms) || ($perms & 0077) !== 0) {
            @chmod($path, 0600);
        }
        return true;
    } finally {
        @flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/**
 * Compare installed files against the stored manifest. Returns a report of
 * matches, mismatches, and missing files.
 */
function portal_release_check_integrity(string $root): array
{
    $stored = portal_release_read_integrity_manifest($root);
    if ($stored === null) {
        return ['ok' => false, 'code' => 'manifest_missing', 'matched' => [], 'mismatched' => [], 'missing' => [], 'extra' => []];
    }

    $current = portal_release_build_integrity_manifest($root);
    if (($current['ok'] ?? false) !== true) {
        return ['ok' => false, 'code' => $current['code'] ?? 'build_failed', 'matched' => [], 'mismatched' => [], 'missing' => [], 'extra' => []];
    }

    $storedManifest = $stored['manifest'] ?? [];
    $currentManifest = $current['manifest'] ?? [];

    $matched = [];
    $mismatched = [];
    $missing = [];
    $extra = [];

    foreach ($storedManifest as $path => $expected) {
        if ($expected === null) {
            continue;
        }
        if (!isset($currentManifest[$path]) || $currentManifest[$path] === null) {
            $missing[] = $path;
            continue;
        }
        if (hash_equals($expected['sha256'], $currentManifest[$path]['sha256'])) {
            $matched[] = $path;
        } else {
            $mismatched[] = $path;
        }
    }

    // Files present now but not in the stored manifest (new files added manually).
    foreach ($currentManifest as $path => $entry) {
        if (!isset($storedManifest[$path])) {
            $extra[] = $path;
        }
    }

    $ok = $mismatched === [] && $missing === [];
    return [
        'ok' => $ok,
        'code' => $ok ? 'integrity_ok' : 'integrity_mismatch',
        'matched' => $matched,
        'mismatched' => $mismatched,
        'missing' => $missing,
        'extra' => $extra,
        'stored_created_at' => $stored['created_at'] ?? null,
    ];
}

/**
 * Self-heal: detect corrupted or missing files and restore them from the
 * stored manifest's hash by re-downloading the release package.
 *
 * The healing process:
 * 1. Check integrity against the stored manifest.
 * 2. If mismatched, download the latest GitHub release ZIP.
 * 3. Verify the ZIP against the expected manifest hashes.
 * 4. Restore only the mismatched/missing files from the ZIP.
 * 5. Rebuild and store a fresh integrity manifest.
 *
 * Returns a detailed report of what was healed.
 */
function portal_release_self_heal(string $root, ?int $maxRepairs = 50): array
{
    $realRoot = realpath($root);
    if ($realRoot === false || is_link($root)) {
        return ['ok' => false, 'code' => 'application_root_unavailable', 'healed' => []];
    }

    $report = ['ok' => false, 'code' => '', 'healed' => [], 'skipped' => [], 'failed' => []];

    // Step 1: Check integrity.
    $integrity = portal_release_check_integrity($realRoot);
    if (($integrity['ok'] ?? false) === true) {
        return ['ok' => true, 'code' => 'already_healthy', 'healed' => [], 'skipped' => [], 'failed' => []];
    }

    $issues = [];
    foreach ($integrity['mismatched'] as $path) {
        $issues[$path] = 'mismatched';
    }
    foreach ($integrity['missing'] as $path) {
        $issues[$path] = 'missing';
    }

    if ($issues === []) {
        return ['ok' => true, 'code' => 'already_healthy', 'healed' => [], 'skipped' => [], 'failed' => []];
    }

    if (count($issues) > (int)$maxRepairs) {
        $report['code'] = 'too_many_issues';
        $report['failed'] = array_keys($issues);
        return $report;
    }

    // Step 2: Download the latest GitHub release ZIP.
    if (!class_exists(ZipArchive::class)) {
        $report['code'] = 'zip_extension_unavailable';
        $report['failed'] = array_keys($issues);
        return $report;
    }

    $release = portal_github_release_metadata();
    if (($release['ok'] ?? false) !== true) {
        $report['code'] = 'no_release_available';
        $report['failed'] = array_keys($issues);
        return $report;
    }

    $zipPath = portal_release_create_temp_file($realRoot);
    if (!is_string($zipPath)) {
        $report['code'] = 'temporary_storage_unavailable';
        $report['failed'] = array_keys($issues);
        return $report;
    }

    try {
        $download = portal_github_release_download($release['commit'], $zipPath);
        if (($download['ok'] ?? false) !== true) {
            $report['code'] = (string)($download['code'] ?? 'download_failed');
            $report['failed'] = array_keys($issues);
            return $report;
        }

        // Step 3: Read the ZIP and build its manifest.
        $zip = new ZipArchive();
        if ($zip->open(realpath($zipPath) ?: $zipPath, ZipArchive::RDONLY) !== true) {
            $report['code'] = 'zip_invalid';
            $report['failed'] = array_keys($issues);
            return $report;
        }

        try {
            $zipData = portal_github_release_read_zip($zip, $release['tag']);
            if (($zipData['ok'] ?? false) !== true) {
                $report['code'] = (string)($zipData['code'] ?? 'zip_invalid');
                $report['failed'] = array_keys($issues);
                return $report;
            }

            $zipManifest = [];
            foreach ($zipData['manifest']['files'] as $entry) {
                $zipManifest[$entry['path']] = $entry;
            }

            // Step 4: Restore only the problematic files.
            $healed = [];
            $failed = [];
            $skipped = [];

            foreach (array_keys($issues) as $path) {
                $entry = $zipManifest[$path] ?? null;
                if (!is_array($entry)) {
                    // File not in the release ZIP — skip it.
                    $skipped[] = $path;
                    continue;
                }

                $resolved = portal_release_resolve_target($realRoot, $path);
                if (($resolved['ok'] ?? false) !== true) {
                    $failed[] = $path;
                    continue;
                }

                $entryIndex = $zipData['indices'][$path] ?? null;
                if (!is_int($entryIndex)) {
                    $failed[] = $path;
                    continue;
                }

                // Stream the file from the ZIP to a temp file, verify hash, then replace.
                $parent = dirname($resolved['path']);
                if (!is_dir($parent) || is_link($parent) || !is_writable($parent)) {
                    $failed[] = $path;
                    continue;
                }

                $tempFile = @tempnam($parent, '.tadega-heal-');
                if (!is_string($tempFile) || $tempFile === '' || is_link($tempFile)) {
                    $failed[] = $path;
                    continue;
                }

                $stream = $zip->getStream((string)$zip->getNameIndex($entryIndex));
                if (!is_resource($stream)) {
                    @unlink($tempFile);
                    $failed[] = $path;
                    continue;
                }

                $ctx = hash_init('sha256');
                $read = 0;
                $valid = true;
                while (!feof($stream)) {
                    $chunk = fread($stream, 8192);
                    if (!is_string($chunk) || ($chunk === '' && !feof($stream))) {
                        $valid = false;
                        break;
                    }
                    $read += strlen($chunk);
                    if ($read > $entry['size']) {
                        $valid = false;
                        break;
                    }
                    hash_update($ctx, $chunk);
                    fwrite(@fopen($tempFile, 'cb'), $chunk);
                }
                fclose($stream);

                $actualHash = hash_final($ctx);
                if (!$valid || $read !== $entry['size'] || !hash_equals($entry['sha256'], $actualHash)) {
                    @unlink($tempFile);
                    $failed[] = $path;
                    continue;
                }

                // Verify the temp file hash.
                $tempHash = @hash_file('sha256', $tempFile);
                if (!is_string($tempHash) || !hash_equals($entry['sha256'], $tempHash)) {
                    @unlink($tempFile);
                    $failed[] = $path;
                    continue;
                }

                // Replace the target file.
                if (!@rename($tempFile, $resolved['path'])) {
                    @unlink($tempFile);
                    $failed[] = $path;
                    continue;
                }

                // Verify the installed file.
                $installedHash = @hash_file('sha256', $resolved['path']);
                if (!is_string($installedHash) || !hash_equals($entry['sha256'], $installedHash)) {
                    $failed[] = $path;
                    continue;
                }

                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate($resolved['path'], true);
                }

                $healed[] = $path;
            }

            // Step 5: Rebuild and store a fresh integrity manifest.
            $freshManifest = portal_release_build_integrity_manifest($realRoot);
            if (($freshManifest['ok'] ?? false) === true) {
                portal_release_write_integrity_manifest($realRoot, $freshManifest);
            }

            $report['ok'] = $healed !== [];
            $report['code'] = $healed !== [] ? 'healed' : ($failed !== [] ? 'heal_partial_failure' : 'no_repair_needed');
            $report['healed'] = $healed;
            $report['skipped'] = $skipped;
            $report['failed'] = $failed;

            // Log the healing event.
            if (function_exists('TadegaPrivacyLogger')) {
                TadegaPrivacyLogger::event('release.self_healed', [
                    'tag' => $release['tag'],
                    'healed_count' => count($healed),
                    'failed_count' => count($failed),
                ]);
            }

            return $report;
        } finally {
            $zip->close();
        }
    } finally {
        @unlink($zipPath);
    }
}

/**
 * Register the integrity manifest after a successful install or check.
 * Called automatically by the install path and the manual check.
 */
function portal_release_record_integrity(string $root): bool
{
    $realRoot = realpath($root);
    if ($realRoot === false) {
        return false;
    }
    $manifest = portal_release_build_integrity_manifest($realRoot);
    if (($manifest['ok'] ?? false) !== true) {
        return false;
    }
    return portal_release_write_integrity_manifest($realRoot, $manifest);
}

/**
 * Periodic self-healing sweep: check integrity and heal if needed.
 * Returns a summary of the healing result.
 *
 * Designed to be called from the admin page load or the auto-status path.
 * Only heals when issues are detected; otherwise returns already_healthy.
 */
function portal_release_auto_heal_sweep(string $root): array
{
    // Only run on admin page loads, not on every request.
    // The auto-status cache already provides hourly cadence.
    $storage = $root . '/storage';
    $guard = $storage . '/.htaccess';
    if (is_link($storage) || !is_dir($storage) || is_link($guard) || !is_file($guard)) {
        return ['ok' => false, 'code' => 'storage_unavailable', 'healed' => []];
    }
    if (!preg_match('/^\s*(?:Require\s+all\s+denied|Deny\s+from\s+all)\b/im', (string)@file_get_contents($guard))) {
        return ['ok' => false, 'code' => 'storage_unavailable', 'healed' => []];
    }

    // Check if a heal was recently performed to avoid thrashing.
    $healMarker = $storage . '/release_heal_marker.json';
    if (is_file($healMarker) && !is_link($healMarker)) {
        $markerData = json_decode((string)@file_get_contents($healMarker), true);
        if (is_array($markerData) && is_int($markerData['last_heal_at'] ?? null)) {
            if (time() - $markerData['last_heal_at'] < 3600) {
                return ['ok' => false, 'code' => 'heal_recently_attempted', 'healed' => []];
            }
        }
    }

    $result = portal_release_self_heal($root);

    // Record the heal attempt timestamp.
    if (is_array($result) && ($result['ok'] ?? false) === true) {
        @save_data($healMarker, ['last_heal_at' => time(), 'result' => $result['code']]);
    } elseif (is_array($result) && ($result['code'] ?? '') !== 'already_healthy') {
        @save_data($healMarker, ['last_heal_at' => time(), 'result' => $result['code']]);
    }

    return $result;
}
