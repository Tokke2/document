<?php
declare(strict_types=1);

/** Private, immutable daily snapshots. Never creates/rewrites live registers. */
function portal_register_backup_sources(): array
{
    return ['customers.json', 'invoice_articles.json', 'protocol_articles.json'];
}

function portal_register_backup_storage(string $root): ?string
{
    $real = realpath($root);
    if ($real === false || is_link($root) || !is_dir($real)) return null;
    $storage = $real . '/storage';
    $guard = $storage . '/.htaccess';
    if (is_link($storage) || !is_dir($storage) || realpath($storage) !== $storage || is_link($guard) || !is_file($guard)) return null;
    $rules = @file_get_contents($guard);
    if (!is_string($rules) || preg_match('/(?:Require\s+all\s+denied|Deny\s+from\s+all)/i', $rules) !== 1) return null;
    return $storage;
}

function portal_register_backup_valid_date(string $date): bool
{
    if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/D', $date) !== 1) return false;
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Europe/Stockholm'));
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

/** Validates the snapshot's shape and the byte/hash integrity of every register. */
function portal_register_backup_read(string $path, string $date): ?array
{
    clearstatcache(true, $path);
    if (!portal_register_backup_valid_date($date) || is_link($path) || !is_file($path) || !is_readable($path)) return null;
    $size = @filesize($path);
    if (!is_int($size) || $size < 1 || $size > 33554432) return null;
    $json = @file_get_contents($path);
    if (!is_string($json)) return null;
    try { $snapshot = json_decode($json, true, 512, JSON_THROW_ON_ERROR); }
    catch (JsonException) { return null; }
    if (!is_array($snapshot) || ($snapshot['schema'] ?? null) !== 1 || ($snapshot['date'] ?? '') !== $date || ($snapshot['timezone'] ?? '') !== 'Europe/Stockholm' || !is_int($snapshot['created_at'] ?? null) || !is_array($snapshot['files'] ?? null) || array_keys($snapshot['files']) !== portal_register_backup_sources()) return null;
    foreach ($snapshot['files'] as $entry) {
        if (!is_array($entry) || !is_bool($entry['present'] ?? null)) return null;
        if (!$entry['present']) {
            if (($entry['bytes'] ?? null) !== 0 || !array_key_exists('contents', $entry) || $entry['contents'] !== null || !array_key_exists('sha256', $entry) || $entry['sha256'] !== null) return null;
            continue;
        }
        if (!is_string($entry['contents'] ?? null) || strlen($entry['contents']) > 8388608 || ($entry['bytes'] ?? null) !== strlen($entry['contents']) || !is_string($entry['sha256'] ?? null) || !hash_equals(hash('sha256', $entry['contents']), $entry['sha256'])) return null;
        try { $data = json_decode($entry['contents'], true, 512, JSON_THROW_ON_ERROR); }
        catch (JsonException) { return null; }
        if (!is_array($data)) return null;
    }
    return $snapshot;
}

/** Safe path for authenticated download; no caller-provided filename/path. */
function portal_register_backup_path(string $root, string $date): ?string
{
    $storage = portal_register_backup_storage($root);
    if ($storage === null || !portal_register_backup_valid_date($date)) return null;
    $dir = $storage . '/register-backups';
    if (is_link($dir) || !is_dir($dir) || realpath($dir) !== $dir) return null;
    $path = $dir . '/registers-' . $date . '.json';
    return portal_register_backup_read($path, $date) !== null ? $path : null;
}

function portal_register_backup_status(string $root): ?array
{
    $storage = portal_register_backup_storage($root);
    if ($storage === null) return null;
    $path = $storage . '/register_backup_status.json';
    if (is_link($path) || !is_file($path) || (@filesize($path) ?: 0) > 4096) return null;
    $json = @file_get_contents($path);
    if (!is_string($json)) return null;
    try { $status = json_decode($json, true, 16, JSON_THROW_ON_ERROR); }
    catch (JsonException) { return null; }
    return is_array($status) && is_bool($status['ok'] ?? null) && is_string($status['code'] ?? null) && portal_register_backup_valid_date((string) ($status['date'] ?? '')) ? $status : null;
}

/** Best-effort non-sensitive status; failure never modifies a completed archive. */
function portal_register_backup_store_status(string $root, array $result): void
{
    $storage = portal_register_backup_storage($root);
    if ($storage === null) return;
    $path = $storage . '/register_backup_status.json';
    if (is_link($path)) return;
    $previous = portal_register_backup_status($root);
    if ($previous === $result) return;
    $mask = umask(0077); $temp = @tempnam($storage, '.register-status-'); umask($mask);
    if (!is_string($temp) || dirname($temp) !== $storage) { if (is_string($temp)) @unlink($temp); return; }
    try {
        $json = json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
        if (@file_put_contents($temp, $json, LOCK_EX) !== strlen($json)) return;
        @chmod($temp, 0600);
        if (!is_link($path)) @rename($temp, $path);
    } finally { if (is_file($temp)) @unlink($temp); }
}

function portal_register_backup_daily(string $root, ?int $now = null): array
{
    $now ??= time();
    $date = (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone('Europe/Stockholm'))->format('Y-m-d');
    $result = portal_register_backup_daily_run($root, $date, $now);
    if (($result['code'] ?? '') !== 'backup_busy') portal_register_backup_store_status($root, $result);
    return $result;
}

function portal_register_backup_daily_run(string $root, string $date, int $now): array
{
    $fail = static fn(string $code): array => ['ok' => false, 'code' => $code, 'date' => $date];
    $storage = portal_register_backup_storage($root);
    if ($storage === null) return $fail('storage_unsafe');
    $dir = $storage . '/register-backups';
    if (is_link($dir)) return $fail('backup_path_unsafe');
    $mask = umask(0077);
    try { if (!is_dir($dir) && !@mkdir($dir, 0700)) return $fail('backup_directory_failed'); }
    finally { umask($mask); }
    if (realpath($dir) !== $dir) return $fail('backup_path_unsafe');
    @chmod($dir, 0700);
    $lockPath = $dir . '/.daily.lock';
    if (is_link($lockPath)) return $fail('backup_lock_unsafe');
    $mask = umask(0077); $lock = @fopen($lockPath, 'c'); umask($mask);
    if (!is_resource($lock)) return $fail('backup_lock_failed');
    $temp = null;
    try {
        if (!@flock($lock, LOCK_EX | LOCK_NB)) return $fail('backup_busy');
        $path = $dir . '/registers-' . $date . '.json';
        clearstatcache(true, $path);
        // Never replace even a corrupt archive. Keep the evidence for admin.
        if (is_link($path) || file_exists($path)) {
            $existing = portal_register_backup_read($path, $date);
            return $existing !== null
                ? ['ok' => true, 'code' => 'already_backed_up', 'date' => $date, 'created_at' => $existing['created_at']]
                : $fail('existing_backup_invalid');
        }
        $files = [];
        foreach (portal_register_backup_sources() as $name) {
            $source = $storage . '/' . $name;
            clearstatcache(true, $source);
            if (is_link($source)) return $fail('source_unsafe');
            if (!file_exists($source)) {
                $files[$name] = ['present' => false, 'bytes' => 0, 'sha256' => null, 'contents' => null];
                continue;
            }
            $size = @filesize($source);
            if (!is_file($source) || !is_readable($source) || !is_int($size) || $size < 1 || $size > 8388608) return $fail('source_unreadable');
            $contents = @file_get_contents($source);
            if (!is_string($contents) || strlen($contents) > 8388608) return $fail('source_unreadable');
            try { $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR); }
            catch (JsonException) { return $fail('source_invalid_json'); }
            if (!is_array($data)) return $fail('source_invalid_json');
            $files[$name] = ['present' => true, 'bytes' => strlen($contents), 'sha256' => hash('sha256', $contents), 'contents' => $contents];
        }
        try {
            $json = json_encode(['schema' => 1, 'date' => $date, 'timezone' => 'Europe/Stockholm', 'created_at' => $now, 'files' => $files], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
        } catch (JsonException) { return $fail('snapshot_encode_failed'); }
        if (strlen($json) > 33554432) return $fail('snapshot_too_large');
        $mask = umask(0077); $temp = @tempnam($dir, '.register-snapshot-'); umask($mask);
        if (!is_string($temp) || dirname($temp) !== $dir) return $fail('snapshot_temp_failed');
        @chmod($temp, 0600);
        if (@file_put_contents($temp, $json, LOCK_EX) !== strlen($json) || portal_register_backup_read($temp, $date) === null) return $fail('snapshot_write_failed');
        // Exclusive creation never overwrites an existing destination. A killed
        // write leaves an invalid archive for admin, never a false success.
        $mask = umask(0077); $destination = @fopen($path, 'x+b'); umask($mask);
        if (!is_resource($destination)) return $fail('snapshot_publish_failed');
        $source = @fopen($temp, 'rb');
        $written = is_resource($source) ? @stream_copy_to_stream($source, $destination) : false;
        if (is_resource($source)) fclose($source);
        $flushed = @fflush($destination);
        if (function_exists('fsync')) $flushed = @fsync($destination) && $flushed;
        fclose($destination);
        if ($written !== strlen($json) || !$flushed || portal_register_backup_read($path, $date) === null) {
            @unlink($path); // Only the new file exclusively created by this call.
            return $fail('snapshot_publish_failed');
        }
        @unlink($temp); $temp = null;
        return ['ok' => true, 'code' => 'created', 'date' => $date, 'created_at' => $now];
    } finally {
        if (is_string($temp) && is_file($temp)) @unlink($temp);
        @flock($lock, LOCK_UN); fclose($lock);
    }
}

/** Lists dates only. Contents are served only by the central-admin controller. */
function portal_register_backup_dates(string $root): array
{
    $storage = portal_register_backup_storage($root);
    if ($storage === null || is_link($storage . '/register-backups')) return [];
    $dates = [];
    foreach (glob($storage . '/register-backups/registers-*.json') ?: [] as $path) {
        if (preg_match('/\Aregisters-(\d{4}-\d{2}-\d{2})\.json\z/D', basename($path), $match) === 1 && !is_link($path) && is_file($path) && portal_register_backup_valid_date($match[1])) $dates[] = $match[1];
    }
    rsort($dates, SORT_STRING);
    return $dates;
}
