<?php
declare(strict_types=1);
/** Staff-only, explicitly saved unsigned damage-form drafts. Not an audit log. */
function portal_skade_draft_actor(): ?array
{
    if (!empty($GLOBALS['portalIsScopedPwa']) || !empty($GLOBALS['isSkadeCustomerMode'])) return null;
    $actor = function_exists('portal_invoice_auth_current_user') ? portal_invoice_auth_current_user() : null;
    if (!is_array($actor) && function_exists('portal_central_admin_auth_portal_user')) $actor = portal_central_admin_auth_portal_user();
    return is_array($actor) && (string) ($actor['id'] ?? '') !== '' ? $actor : null;
}
function portal_skade_draft_read(): ?array
{
    $dir = __DIR__ . '/../storage'; $path = $dir . '/skade_drafts.json';
    $guard = $dir . '/.htaccess';
    if (is_link($dir) || is_link($guard) || !is_file($guard) || !preg_match('/^\s*(?:Require\s+all\s+denied|Deny\s+from\s+all)\b/im', (string) @file_get_contents($guard)) || is_link($path) || app_safe_data_path($path) === null) return null;
    if (!file_exists($path)) return [];
    if (!is_file($path) || !is_readable($path) || (int) @filesize($path) > 50000000) return null;
    try { $data = json_decode((string) @file_get_contents($path), true, 512, JSON_THROW_ON_ERROR); } catch (Throwable $e) { return null; }
    return is_array($data) ? $data : null;
}
function portal_skade_draft_mutate(callable $fn): array
{
    $path = __DIR__ . '/../storage/skade_drafts.json'; $lockPath = $path . '.guard.lock';
    if (is_link($lockPath) || is_link($path . '.lock') || portal_skade_draft_read() === null) return ['ok'=>false,'code'=>'storage'];
    $mask = umask(0077); $lock = @fopen($lockPath, 'c'); umask($mask);
    if (!is_resource($lock)) return ['ok'=>false,'code'=>'storage'];
    @chmod($lockPath, 0600);
    if (!@flock($lock, LOCK_EX)) { fclose($lock); return ['ok'=>false,'code'=>'storage']; }
    try {
        $all = portal_skade_draft_read(); if (!is_array($all)) return ['ok'=>false,'code'=>'storage'];
        $result = $fn($all);
        if (!is_array($result) || !($result['ok'] ?? false)) return is_array($result) ? $result : ['ok'=>false,'code'=>'storage'];
        $encoded = json_encode($all, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($encoded) || strlen($encoded) > 49000000 || !save_data($path, $all)) return ['ok'=>false,'code'=>'storage'];
        return $result;
    } finally { @flock($lock, LOCK_UN); fclose($lock); }
}
function portal_skade_draft_values(mixed $input): ?array
{
    if (!is_array($input)) return null;
    $limits = ['namn_adress'=>250,'person_orgnr'=>40,'telefon'=>40,'epost'=>254,'regnr'=>12,'modell'=>70,'matarstallning'=>20,'forsakringsbolag'=>70,'skadedatum'=>32,'skadeplats'=>80,'skadenummer'=>80,'foretag'=>1,'nya_torkarblad_bestalls'=>1];
    $clean=[];
    foreach ($limits as $key=>$max) {
        $value=$input[$key] ?? ''; if (!is_string($value) || preg_match('//u',$value)!==1 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$value)) return null;
        $length=function_exists('mb_strlen') ? mb_strlen($value,'UTF-8') : preg_match_all('/./us',$value);
        if ($length === false || $length > $max) return null;
        if (in_array($key,['foretag','nya_torkarblad_bestalls'],true) && !in_array($value,['','1'],true)) return null;
        $clean[$key]=$value;
    }
    require_once __DIR__ . '/skadeblankett_pdf.php';
    foreach (['photo_damage','photo_front'] as $key) {
        $value=$input[$key] ?? ''; if (!is_string($value)) return null;
        if ($value !== '' && skade_photo_data_uri_bytes($value) === null) return null;
        $clean[$key]=$value;
    }
    return $clean; // Never persist a signature or confirmation in an unsigned draft.
}
function portal_skade_draft_save(array $input, string $id, string $revision): array
{
    $data=portal_skade_draft_values($input); if ($data === null) return ['ok'=>false,'code'=>'invalid'];
    if ($id !== '' && !preg_match('/\A[a-f0-9]{32}\z/D',$id)) return ['ok'=>false,'code'=>'invalid'];
    if ($id !== '' && !preg_match('/\A[a-f0-9]{32}\z/D',$revision)) return ['ok'=>false,'code'=>'invalid'];
    try { $newId=$id ?: bin2hex(random_bytes(16)); $newRevision=bin2hex(random_bytes(16)); } catch (Throwable $e) { return ['ok'=>false,'code'=>'storage']; }
    return portal_skade_draft_mutate(static function(array &$all) use($id,$revision,$newId,$newRevision,$data): array {
        if ($id !== '' && (!isset($all[$id]) || !is_array($all[$id]) || !is_string($all[$id]['revision'] ?? null) || !hash_equals($all[$id]['revision'],$revision))) return ['ok'=>false,'code'=>'stale'];
        if ($id === '' && (isset($all[$newId]) || count($all) >= 1000)) return ['ok'=>false,'code'=>'storage'];
        $all[$newId]=['revision'=>$newRevision,'updated_at'=>gmdate('Y-m-d\TH:i:s\Z'),'form_data'=>$data];
        return ['ok'=>true,'id'=>$newId];
    });
}
function portal_skade_draft_delete(string $id, string $revision): array
{
    if (!preg_match('/\A[a-f0-9]{32}\z/D',$id) || !preg_match('/\A[a-f0-9]{32}\z/D',$revision)) return ['ok'=>false,'code'=>'invalid'];
    return portal_skade_draft_mutate(static function(array &$all) use($id,$revision): array {
        if (!isset($all[$id]) || !is_array($all[$id]) || !is_string($all[$id]['revision'] ?? null) || !hash_equals($all[$id]['revision'],$revision)) return ['ok'=>false,'code'=>'stale'];
        unset($all[$id]); return ['ok'=>true];
    });
}
