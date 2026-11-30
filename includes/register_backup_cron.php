<?php
declare(strict_types=1);

// Schedule this CLI file on the server, e.g. hourly: the Stockholm calendar-day
// lock still permits only one completed snapshot per day. Never callable by HTTP.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/register_backup.php';
require_once __DIR__ . '/logger.php';
$result = portal_register_backup_daily(dirname(__DIR__));
if (!($result['ok'] ?? false) && ($result['code'] ?? '') !== 'backup_busy') {
    TadegaPrivacyLogger::diagnostic('app_error', null, __FILE__, __LINE__, '', 'settings', 0, 'register.backup_failed');
}
echo ($result['ok'] ? 'OK ' : 'ERROR ') . $result['date'] . ' ' . $result['code'] . PHP_EOL;
exit($result['ok'] ? 0 : 1);
