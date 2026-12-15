<?php
declare(strict_types=1);
$overlatelseCustomerMode = isset($isSkadeCustomerMode) && $isSkadeCustomerMode === true
    && ($activeTab ?? '') === 'overlatelseavtal';
$overlatelseBolag = [
    'trygg-hansa' => [
        'sv' => 'Trygg Hansa',
        'en' => 'Trygg Hansa',
    ],
    'lansforsakringar' => [
        'sv' => 'Länsförsäkringar',
        'en' => 'Länsförsäkringar',
    ],
];
$overlatelseRequestedBolag = isset($_GET['bolag']) && is_string($_GET['bolag']) ? trim($_GET['bolag']) : '';
if ($overlatelseRequestedBolag === '') {
    $overlatelseRequestedBolag = isset($_POST['o']['bolag']) && is_string($_POST['o']['bolag']) ? trim($_POST['o']['bolag']) : '';
}
$overlatelseActiveBolag = 'trygg-hansa';
if (isset($overlatelseBolag[$overlatelseRequestedBolag])) {
    $overlatelseActiveBolag = $overlatelseRequestedBolag;
}
$overlatelseBolagLabel = $overlatelseBolag[$overlatelseActiveBolag][($portalLanguage ?? 'sv') === 'en' ? 'en' : 'sv'];

$overlatelseAdminCanOmitAgreementDate = !$overlatelseCustomerMode && function_exists('portal_skade_admin_can_omit_accident_date')
    && portal_skade_admin_can_omit_accident_date();
$overlatelseCompanySettings = function_exists('load_settings') ? load_settings() : [];
$overlatelseCompanyName = is_string($overlatelseCompanySettings['company_name'] ?? null) ? trim($overlatelseCompanySettings['company_name']) : '';
$overlatelseCompanyOrgnr = is_string($overlatelseCompanySettings['company_orgnr'] ?? null) ? trim($overlatelseCompanySettings['company_orgnr']) : '';
$overlatelseTextFitConfirmationRequired = !empty($portalOverlatelseTextFitConfirmationRequired);
$overlatelseEditAttempted = false;
$overlatelseEditRecord = null;
$overlatelseEditId = '';
$overlatelseEditSourceFile = '';
$overlatelseEditError = '';
$overlatelseEditSignatureDataUri = '';
$requestedOverlatelseEditId = '';
if (isset($_GET['edit_id']) && is_string($_GET['edit_id'])) {
    $requestedOverlatelseEditId = $_GET['edit_id'];
} elseif (isset($_POST['edit_id']) && is_string($_POST['edit_id'])) {
    $requestedOverlatelseEditId = $_POST['edit_id'];
}
if (!$overlatelseCustomerMode && $requestedOverlatelseEditId !== '') {
    $overlatelseEditAttempted = true;
    if (!preg_match('/\\A[a-f0-9]{32}\\z/', $requestedOverlatelseEditId) || !function_exists('portal_overlatelse_editable_record_by_id')) {
        $overlatelseEditError = 'Redigeringslänken kunde inte verifieras. Öppna posten igen från Historik.';
    } else {
        $candidateEditRecord = portal_overlatelse_editable_record_by_id($requestedOverlatelseEditId);
        if (!is_array($candidateEditRecord)) {
            $overlatelseEditError = 'Posten saknar sparade formuläruppgifter eller den tidigare PDF:en finns inte kvar. Äldre avtal kan öppnas som PDF men inte fyllas i automatiskt.';
        } else {
            $overlatelseEditSignatureDataUri = portal_overlatelse_signature_data_uri_from_record($candidateEditRecord);
            if ($overlatelseEditSignatureDataUri === null || (!empty($candidateEditRecord['signature_drawn']) && $overlatelseEditSignatureDataUri === '')) {
                $overlatelseEditError = 'Den sparade signaturen kunde inte läsas. Den tidigare PDF:en finns kvar; kontakta administratören innan redigering.';
            } else {
                $overlatelseEditRecord = $candidateEditRecord;
                $overlatelseEditId = $requestedOverlatelseEditId;
                $overlatelseEditSourceFile = (string) ($candidateEditRecord['file'] ?? '');
                if (isset($_POST['edit_source_file']) && is_string($_POST['edit_source_file'])) {
                    $overlatelseEditSourceFile = $_POST['edit_source_file'];
                }
                if (isset($candidateEditRecord['bolag']) && is_string($candidateEditRecord['bolag']) && isset($overlatelseBolag[$candidateEditRecord['bolag']])) {
                    $overlatelseActiveBolag = $candidateEditRecord['bolag'];
                    $overlatelseBolagLabel = $overlatelseBolag[$overlatelseActiveBolag][($portalLanguage ?? 'sv') === 'en' ? 'en' : 'sv'];
                }
            }
        }
    }
}
if ($requestedOverlatelseEditId !== '' && isset($portalPostError) && is_string($portalPostError) && str_starts_with($portalPostError, 'Posten har ändrats sedan du öppnade den.')) {
    $overlatelseEditError = 'Posten har ändrats i Historik sedan du öppnade den. Ladda om den från Historik innan du fortsätter.';
}
$overlatelseEditMode = is_array($overlatelseEditRecord) && $overlatelseEditError === '';
$overlatelseAwaitingSignature = $overlatelseEditMode && !empty($overlatelseEditRecord['signature_pending']);
$overlatelseCustomerDone = $overlatelseCustomerMode && isset($_GET['done']) && is_string($_GET['done']) && $_GET['done'] === '1';
$overlatelseCustomerError = '';
if ($overlatelseCustomerMode) {
    if (!empty($portalCsrfFailed)) {
        $overlatelseCustomerError = 'Säkerhetskontrollen misslyckades. Dina uppgifter är kvar i formuläret – tryck på Skicka igen. Om det inte går, be personalen om hjälp.';
    } elseif (empty($csrfReady)) {
        $overlatelseCustomerError = 'Formuläret kan inte skickas just nu. Be personalen om hjälp.';
    } elseif (!$overlatelseTextFitConfirmationRequired && isset($portalPostError) && is_string($portalPostError) && $portalPostError !== '') {
        $overlatelseCustomerError = str_starts_with($portalPostError, 'Överlåtelseavtalet')
            ? 'Överlåtelseavtalet kan redan vara under behandling. Skicka inte in det igen; be personalen kontrollera statusen.'
            : $portalPostError . ' Dina övriga uppgifter är kvar i formuläret – rätta det markerade fältet och skicka igen.';
    }
}
$overlatelseSubmissionBlocked = $overlatelseCustomerMode && isset($portalPostError) && is_string($portalPostError) && str_starts_with($portalPostError, 'Överlåtelseavtalet');
$overlatelseValidationError = isset($portalPostError) && is_string($portalPostError) && $portalPostError !== '';
$overlatelseSubmissionToken = function_exists('portal_overlatelse_new_action_token')
    ? portal_overlatelse_new_action_token($overlatelseEditMode ? 'edit' : 'submission', $overlatelseEditMode ? $overlatelseEditId : '')
    : '';
$overlatelseInput = isset($_POST['o']) && is_array($_POST['o'])
    ? $_POST['o']
    : (is_array($overlatelseEditRecord['form_data'] ?? null) ? $overlatelseEditRecord['form_data'] : []);
if ($overlatelseEditMode && !isset($_POST['o']) && $overlatelseEditSignatureDataUri !== '') {
    $overlatelseInput['signature_png'] = $overlatelseEditSignatureDataUri;
}
if (!isset($overlatelseInput['bolag']) || !is_string($overlatelseInput['bolag']) || !isset($overlatelseBolag[$overlatelseInput['bolag']])) {
    $overlatelseInput['bolag'] = $overlatelseActiveBolag;
}
$overlatelseText = static function (string $key, string $fallback = '') use ($overlatelseInput): string {
    $value = $overlatelseInput[$key] ?? $fallback;
    return h(is_string($value) ? $value : $fallback);
};
$overlatelseChecked = static function (string $key, string $value = '1') use ($overlatelseInput): bool {
    $current = $overlatelseInput[$key] ?? null;
    return is_string($current) ? $current === $value : (is_array($current) && in_array($value, $current, true));
};

// Template discovery: one uploaded PDF per insurer in pdf/overlatelseavtal/.
$overlatelseTemplateNames = [
    'trygg-hansa' => ['Overlatelseavtal_Trygg-Hansa_Bilglas_Stenskott_Rutbyte.pdf', 'Överlåtelseavtal Trygg Hansa.pdf', 'Överlåtelseavtal_Trygg-Hansa.pdf'],
    'lansforsakringar' => ['ÖVERLÄTELSEAVTAL AV FÖRSÄKRINGSERSÄTTNING LF.pdf', 'Överlåtelseavtal Länsförsäkringar.pdf', 'Överlåtelseavtal_Länsförsäkringar.pdf', 'Överlåtelseavtal_Lansforsakringar.pdf'],
];
$overlatelseTemplateName = '';
foreach ($overlatelseTemplateNames[$overlatelseActiveBolag] ?? [] as $candidateName) {
    if (is_file(__DIR__ . '/../pdf/overlatelseavtal/' . $candidateName) && !is_link(__DIR__ . '/../pdf/overlatelseavtal/' . $candidateName)) {
        $overlatelseTemplateName = $candidateName;
        break;
    }
}
$overlatelseTemplatePath = $overlatelseTemplateName !== '' ? __DIR__ . '/../pdf/overlatelseavtal/' . $overlatelseTemplateName : '';
$overlatelseViewOriginal = $overlatelseTemplateName !== '' ? '?view_file=' . rawurlencode('pdf/overlatelseavtal/' . $overlatelseTemplateName) : '';
$overlatelseDownloadOriginal = $overlatelseTemplateName !== '' ? '?download_file=' . rawurlencode('pdf/overlatelseavtal/' . $overlatelseTemplateName) : '';
$overlatelseTemplateExists = $overlatelseTemplateName !== '';

$overlatelsePdf = isset($_GET['pdf']) && is_string($_GET['pdf']) ? $_GET['pdf'] : '';
if ($overlatelsePdf === '' && $overlatelseEditMode && is_string($overlatelseEditRecord['file'] ?? null)) {
    $overlatelsePdf = $overlatelseEditRecord['file'];
}
$overlatelsePdfValid = preg_match('~\\Apdf/[A-Z0-9-]{2,12}/Överlåtelseavtal-[a-z0-9-]+-[A-Z0-9-]{2,12}-\d{8}-\d{6}-[a-f0-9]{6}\.pdf\\z~D', $overlatelsePdf) === 1;
if ($overlatelsePdfValid) {
    $overlatelsePdfPath = __DIR__ . '/../' . $overlatelsePdf;
    $overlatelsePdfReal = realpath($overlatelsePdfPath);
    $overlatelsePdfRoot = realpath(__DIR__ . '/../pdf');
    $overlatelsePdfValid = $overlatelsePdfReal !== false && $overlatelsePdfRoot !== false && !is_link($overlatelsePdfPath) && is_file($overlatelsePdfReal)
        && strpos($overlatelsePdfReal, rtrim($overlatelsePdfRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) === 0;
}
$overlatelsePreviewAvailable = $overlatelsePdfValid || $overlatelseTemplateExists;
$overlatelsePreviewUrl = $overlatelsePdfValid ? '?view_file=' . rawurlencode($overlatelsePdf) : $overlatelseViewOriginal;
$overlatelsePreviewDownloadUrl = $overlatelsePdfValid ? '?download_file=' . rawurlencode($overlatelsePdf) : $overlatelseDownloadOriginal;
$overlatelsePreviewTitle = $overlatelsePdfValid ? 'Skapad PDF' : ($overlatelseTemplateExists ? 'Originalavtal' : 'Förhandsvisning saknas');
$overlatelsePreviewDescription = $overlatelsePdfValid
    ? 'Kontrollera överlåtelseavtalet i PDF:en. Verkstadsuppgifterna ska kompletteras.'
    : ($overlatelseTemplateExists ? 'Originalmall · ifyllbar PDF.' : 'Varken skapad PDF eller originalmall kunde visas.');
$overlatelseMailStatus = isset($_GET['mail']) && is_string($_GET['mail']) && in_array($_GET['mail'], ['sent', 'failed', 'pending', 'deferred'], true) ? $_GET['mail'] : '';
if ($overlatelseMailStatus === '' && isset($_GET['email']) && is_string($_GET['email']) && $_GET['email'] === '1') {
    $overlatelseMailStatus = 'sent';
}
$overlatelseSignatureStatus = isset($_GET['sig']) && is_string($_GET['sig']) ? $_GET['sig'] : '';
$overlatelseWasUpdated = isset($_GET['updated']) && is_string($_GET['updated']) && $_GET['updated'] === '1';
$overlatelsePdfTextFitWarning = isset($_GET['text_fit_warning']) && is_string($_GET['text_fit_warning']) && $_GET['text_fit_warning'] === '1';
$overlatelsePdfTextFitFields = isset($_GET['text_fit_fields']) && is_string($_GET['text_fit_fields'])
    ? array_slice(array_values(array_unique(array_filter(array_map('trim', explode(',', $_GET['text_fit_fields'])), static function (string $label): bool { return $label !== ''; }))), 0, 12)
    : [];
$overlatelseEmailRetryResult = isset($_GET['email_retry']) && is_string($_GET['email_retry']) && in_array($_GET['email_retry'], ['sent', 'failed', 'pending'], true) ? $_GET['email_retry'] : '';
$overlatelseEmailRecordId = '';
$overlatelseEmailSent = false;
$overlatelseEmailRetryPending = false;
$overlatelseEmailRetryToken = '';
if (!$overlatelseCustomerMode && $overlatelsePdfValid && function_exists('load_overlatelseavtal')) {
    foreach (load_overlatelseavtal() as $overlatelseRecord) {
        if (!is_array($overlatelseRecord) || ($overlatelseRecord['file'] ?? '') !== $overlatelsePdf) {
            continue;
        }
        $candidateRecordId = isset($overlatelseRecord['id']) && is_string($overlatelseRecord['id']) ? $overlatelseRecord['id'] : '';
        if (!preg_match('/\\A[a-f0-9]{32}\\z/', $candidateRecordId)) {
            break;
        }
        $overlatelseEmailRecordId = $candidateRecordId;
        $storedMailStatus = $overlatelseRecord['email_status'] ?? '';
        if (!empty($overlatelseRecord['signature_pending'])) { $overlatelseMailStatus = 'deferred'; $overlatelseSignatureStatus = 'missing'; break; }
        if (!empty($overlatelseRecord['email_accepted']) || !empty($overlatelseRecord['email_sent']) || in_array($storedMailStatus, ['accepted', 'sent'], true)) {
            $overlatelseEmailSent = true;
            $overlatelseMailStatus = 'sent';
        } elseif (!empty($overlatelseRecord['email_retry_pending']) || in_array($storedMailStatus, ['sending', 'retrying'], true)) {
            $overlatelseEmailRetryPending = true;
            $overlatelseMailStatus = 'pending';
        } elseif ($storedMailStatus === 'failed') {
            $overlatelseMailStatus = 'failed';
        }
        break;
    }
}
if (!$overlatelseCustomerMode && $overlatelseMailStatus === 'failed' && $overlatelseEmailRecordId !== '' && !$overlatelseEmailSent && !$overlatelseEmailRetryPending && function_exists('portal_overlatelse_new_action_token')) {
    $overlatelseEmailRetryToken = portal_overlatelse_new_action_token('email_retry', $overlatelseEmailRecordId);
}
?>
<style>
    .oa-page { --oa-ink:#142b3a; --oa-muted:#667784; --oa-line:#dfe7eb; --oa-brand:#11718a; --oa-bg:#f7fafb; color:var(--oa-ink); }
    .oa-page * { box-sizing:border-box; }
    .oa-hero { display:flex; align-items:flex-start; justify-content:space-between; gap:24px; margin:0 0 20px; padding:24px 26px; border:1px solid #d4e8ed; border-radius:20px; background:linear-gradient(125deg,#f2fbfd 0%,#fff 62%,#edf6f8 100%); box-shadow:0 12px 28px rgba(16,57,73,.06); }
    .oa-hero-kicker { display:flex; align-items:center; gap:8px; margin:0 0 9px; color:#0f6d85; font-size:.72rem; font-weight:850; letter-spacing:.12em; text-transform:uppercase; }
    .oa-hero h2 { max-width:720px; margin:0; color:#163343; font-size:clamp(1.35rem,2.7vw,2rem); letter-spacing:-.035em; line-height:1.16; }
    .oa-hero p { max-width:730px; margin:10px 0 0; color:#5f7180; font-size:.93rem; }
    .oa-device-instructions { display:block; max-width:730px; margin:8px 0 0; color:#657985; font-size:.75rem; line-height:1.5; }
    .oa-hero-actions { display:flex; flex-wrap:wrap; justify-content:flex-end; gap:9px; min-width:190px; }
    .oa-hero-actions .btn { min-height:42px; }
    .oa-layout { display:grid; grid-template-columns:minmax(0,1fr); align-items:start; gap:28px; }
    .oa-main { min-width:0; }
    .oa-card { margin:0 0 20px; padding:26px 28px; border:1px solid var(--oa-line); border-radius:18px; background:#fff; box-shadow:0 7px 22px rgba(16,57,73,.045); }
    .oa-card-head { display:flex; align-items:flex-start; gap:14px; margin:0 0 24px; }
    .oa-step { display:grid; flex:0 0 34px; width:34px; height:34px; place-items:center; border-radius:11px; background:#eaf6f8; color:#0d6a80; font-size:.84rem; font-weight:850; }
    .oa-card-head h3 { margin:0; color:#183645; font-size:1.05rem; letter-spacing:-.015em; }
    .oa-card-head p { margin:4px 0 0; color:var(--oa-muted); font-size:.82rem; }
    .oa-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:20px 20px; }
    .oa-grid-three { grid-template-columns:repeat(3,minmax(0,1fr)); }
    .oa-field { min-width:0; }
    .oa-field-wide { grid-column:1/-1; }
    .oa-readonly { background:#f3f7f8!important; color:#536974!important; cursor:default; }
    .oa-label { display:block; margin:0 0 7px; color:#344957; font-size:.82rem; font-weight:760; }
    .oa-label small { color:#87949d; font-size:.74rem; font-weight:500; }
    .oa-field input:not([type=checkbox]):not([type=radio]), .oa-field select, .oa-field textarea { display:block; width:100%; min-height:48px; padding:13px 15px; border:1px solid #ccd8de; border-radius:12px; background:#fff; color:#172d3a; font:inherit; font-size:.92rem; box-shadow:inset 0 1px 1px rgba(16,57,73,.025); transition:border-color .15s,box-shadow .15s; }
    .oa-field textarea { min-height:104px; resize:vertical; line-height:1.55; }
    .oa-field input:focus, .oa-field select:focus, .oa-field textarea:focus { border-color:#38a0b7; outline:0; box-shadow:0 0 0 3px rgba(17,113,138,.12); }
    .oa-required { color:#b42318; }
    .oa-help { display:block; margin:7px 0 0; color:#75838c; font-size:.75rem; }
    .oa-voice { margin:0 0 16px; border:1px solid #ccd8de; border-radius:12px; background:#f6fbfc; overflow:hidden; }
    .oa-voice > summary { display:flex; align-items:center; gap:9px; padding:10px 14px; cursor:pointer; color:#0f6d84; font-weight:760; font-size:.92rem; user-select:none; }
    .oa-voice > summary::after { content:""; width:8px; height:8px; margin-left:auto; border-right:2px solid currentColor; border-bottom:2px solid currentColor; transform:rotate(45deg) translateY(-2px); }
    .oa-voice[open] > summary::after { transform:rotate(225deg) translateY(-2px); }
    .oa-voice-icon { width:20px; height:20px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
    .oa-register-body { padding:12px 14px; display:block; }
    .oa-register-body label { display:block; font-size:.78rem; font-weight:700; color:#3d5661; margin:8px 0 4px; }
    .oa-register-body select, .oa-register-body textarea { display:block; width:100%; min-height:44px; padding:9px 11px; border:1px solid #ccd8de; border-radius:9px; background:#fff; font:inherit; font-size:.88rem; box-sizing:border-box; }
    .oa-register-body textarea { min-height:80px; resize:vertical; }
    .oa-register-body button { margin-top:6px; }
    .oa-voice-cmd-group { margin:0 0 8px; padding:6px 10px; border-left:3px solid #0f6d84; background:rgba(15,109,132,.07); border-radius:0 6px 6px 0; }
    .oa-voice-cmd-group strong { display:block; font-size:.78rem; color:#0f6d84; margin-bottom:2px; }
    .oa-voice-cmd-group .oa-help { margin:0; }
    .oa-mobile-voice-shortcut { display:inline-flex; min-height:48px; margin:8px 0; }
    @media (max-width:680px) { .oa-mobile-voice-shortcut { display:inline-flex; min-height:48px; width:100%; justify-content:center; margin:8px 0; } }
    .oa-field-error { display:block; margin:6px 0 0; color:#b42318; font-size:.74rem; font-weight:680; line-height:1.35; }
    .oa-field-error[hidden] { display:none!important; }
    .oa-label-row { display:flex; align-items:center; justify-content:space-between; gap:8px; margin:0 0 6px; }
    .oa-label-row .oa-label { margin:0; }
    .oa-field input[aria-invalid="true"], .oa-field select[aria-invalid="true"], .oa-field textarea[aria-invalid="true"] { border-color:#d92d20!important; background:#fff8f7!important; box-shadow:0 0 0 3px rgba(217,45,32,.1)!important; }
    .oa-field.has-error { outline:2px solid #d92d20; outline-offset:3px; border-radius:12px; }
    .oa-field.has-error .oa-label { color:#b42318; }
    .oa-signature { margin-top:16px; padding:15px; border:1px solid #d6e5e9; border-radius:12px; background:#fbfdfe; }
    .oa-signature-title { display:block; margin:0 0 4px; color:#344957; font-size:.83rem; font-weight:780; }
    .oa-signature-copy { margin:0 0 10px; color:#687985; font-size:.75rem; }
    .oa-signature-canvas { display:block; width:100%; height:auto; min-height:180px; border:1px solid #bdcbd1; border-radius:9px; background-color:#fff; background-image:linear-gradient(to bottom, transparent calc(100% - 44px), #c6d4da calc(100% - 43px), #c6d4da calc(100% - 41px), transparent calc(100% - 40px)); background-repeat:no-repeat; cursor:crosshair; touch-action:none; user-select:none; }
    .oa-signature-canvas:focus-visible { outline:3px solid rgba(17,113,138,.2); outline-offset:2px; }
    .oa-signature.has-error { border-color:#d92d20; box-shadow:0 0 0 3px rgba(217,45,32,.1); }
    .oa-signature-canvas[aria-invalid="true"] { border-color:#d92d20; box-shadow:0 0 0 3px rgba(217,45,32,.12); }
    .oa-signature-tools { display:flex; align-items:center; justify-content:space-between; gap:10px; margin-top:8px; }
    .oa-signature-status { color:#687985; font-size:.73rem; }
    .oa-signature-status[data-state="error"] { color:#b42318; font-weight:700; }
    .oa-signature-confirm { margin-top:14px; }
    .oa-signature-disclaimer { display:block; margin:10px 0 0 26px; color:#6e7d86; font-size:.72rem; }
    .oa-sign-note { margin:9px 0 0 26px; color:#6e7d86; font-size:.75rem; }
    .oa-form-actions { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:16px; margin:24px 0 0; }
    .oa-form-actions p { margin:0; color:#71818a; font-size:.78rem; }
    .oa-submit { min-height:48px; padding:12px 19px; border-radius:12px; background:#11718a; font-size:.9rem; box-shadow:0 7px 16px rgba(17,113,138,.17); }
    .oa-preview { position:sticky; top:82px; min-width:0; overflow:hidden; border:1px solid #dce5e9; border-radius:16px; background:#fff; box-shadow:0 7px 22px rgba(16,57,73,.045); }
    .oa-preview-details { min-width:0; }
    .oa-preview-head { display:flex; align-items:center; justify-content:space-between; gap:14px; padding:16px 18px; cursor:pointer; list-style:none; }
    .oa-preview-head::-webkit-details-marker { display:none; }
    .oa-preview-head::marker { content:""; }
    .oa-preview-head-copy { min-width:0; }
    .oa-preview-head h3 { margin:0; color:#173747; font-size:.99rem; }
    .oa-preview-head p { margin:4px 0 0; color:#71818a; font-size:.76rem; }
    .oa-preview-chevron { display:grid; flex:0 0 30px; width:30px; height:30px; place-items:center; border-radius:9px; background:#eff6f7; color:#176f85; font-size:1.2rem; line-height:1; }
    .oa-preview-chevron::before { content:"+"; }
    .oa-preview-details[open] .oa-preview-chevron::before { content:"−"; }
    .oa-preview-content { padding:0 14px 14px; }
    .oa-preview-links { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 12px; }
    .oa-preview-links .btn { flex:1 1 120px; min-width:0; min-height:40px; padding:8px 10px; font-size:.76rem; }
    .oa-pdf-frame { display:block; width:100%; height:min(72vh,820px); min-height:540px; border:1px solid #e3ebee; border-radius:10px; background:#eef2f4; }
    .oa-preview-empty { display:grid; min-height:160px; place-items:center; padding:24px; color:#71818a; text-align:center; font-size:.86rem; }
    .oa-success { display:flex; align-items:flex-start; gap:14px; margin:0 0 17px; padding:16px 18px; border:1px solid #a9e7c0; border-radius:14px; background:#effaf3; color:#105b36; }
    .oa-success-mark { display:grid; flex:0 0 31px; width:31px; height:31px; place-items:center; border-radius:50%; background:#d5f5df; font-weight:900; }
    .oa-success h3 { margin:1px 0 3px; font-size:.94rem; }
    .oa-success p { margin:0; color:#31724d; font-size:.82rem; }
    .oa-success-actions { display:flex; flex-wrap:wrap; gap:8px; margin-top:11px; }
    .oa-text-fit-warning { margin:10px 0; padding:11px 13px; border:1px solid #fedf89; border-left:5px solid #dc6803; border-radius:10px; background:#fffaeb; color:#7a2e0e; font-size:.84rem; line-height:1.5; }
    .oa-text-fit-warning strong { display:block; margin-bottom:3px; color:#7a2e0e; }
    .oa-text-fit-warning p { margin:0; color:#7a2e0e; }
    .oa-mail-note { margin-top:9px!important; color:#8b6114!important; }
    .oa-email-retry { margin-top:10px; padding:12px; border:1px solid #eed99d; border-radius:11px; background:#fffbef; }
    .oa-email-retry p { margin:0 0 9px; color:#6d571f; font-size:.77rem; line-height:1.45; }
    .oa-email-retry .btn { min-height:44px; }
    .oa-kiosk-error { margin:0 0 16px; padding:15px 17px; border:1px solid #fecdca; border-left:5px solid #d92d20; border-radius:12px; background:#fff5f4; color:#912018; font-size:1rem; line-height:1.5; }
    .oa-kiosk-notice { margin:0 0 16px; padding:15px 17px; border:1px solid #a9e7c0; border-left:5px solid #079455; border-radius:12px; background:#effaf3; color:#105b36; }
    .oa-kiosk-notice strong { display:block; margin-bottom:4px; font-size:1.05rem; }
    .oa-kiosk-notice p { margin:0; color:#31724d; font-size:.95rem; line-height:1.5; }
    .oa-kiosk-notice.is-warning { border-color:#fedf89; border-left-color:#dc6803; background:#fffaeb; color:#93370d; }
    .oa-kiosk-notice.is-warning p { color:#93370d; }
    .oa-subtabs { display:flex; flex-wrap:wrap; gap:7px; margin:0 0 18px; }
    .oa-subtab { padding:9px 13px; border:1px solid var(--oa-line); border-radius:999px; background:#fff; color:#475467; text-decoration:none; font-size:.8rem; font-weight:750; }
    .oa-subtab.active { border-color:#bfe1d5; background:#e8f5f0; color:#075c59; box-shadow:inset 0 -2px 0 #0b7a72; }
    @media (max-width:1050px) { .oa-layout { display:flex; flex-direction:column; gap:16px; } .oa-preview { position:static; order:-1; width:100%; } .oa-main { order:0; width:100%; } .oa-pdf-frame { height:min(64vh,680px); min-height:420px; } }
    @media (max-width:680px) { .oa-hero { flex-direction:column; padding:20px 17px; border-radius:15px; } .oa-hero-actions { justify-content:flex-start; } .oa-card { padding:17px 14px; } .oa-grid,.oa-grid-three { grid-template-columns:1fr; } .oa-field-wide { grid-column:1; } .oa-form-actions { align-items:stretch; flex-direction:column; } .oa-form-actions .btn { width:100%; } .oa-preview-head { padding:13px 14px; } .oa-preview-content { padding:0 10px 10px; } .oa-pdf-frame { min-height:360px; height:62vh; } }
    @media print { .oa-hero,.oa-hero-actions,.oa-form-actions,.oa-main,.oa-page form,.oa-kiosk-notice { display:none!important; } .oa-preview-head,.oa-preview-links { display:none!important; } .oa-preview { position:static; width:100%; margin:0; padding:0; border:0; box-shadow:none; } .oa-pdf-frame { height:auto; min-height:0; border:0; border-radius:0; } @page { margin:10mm; } }
    /* Shared Tadega mobile design system for staff and customer PWA modes. */
    .oa-page { --oa-ink:var(--ink); --oa-muted:var(--muted); --oa-line:var(--line); --oa-brand:var(--brand); --oa-bg:var(--canvas); }
    .oa-hero { border-color:#cfe3dc; background:linear-gradient(125deg,#eaf6f0 0%,#fff 58%,#f2f8f5 100%); box-shadow:0 12px 30px rgba(18,54,58,.065); }
    .oa-hero-kicker { color:#0b7068; }
    .oa-card,.oa-preview { border-color:#dce7e4; box-shadow:0 9px 26px rgba(18,54,58,.055); }
    .oa-step { background:#e7f4ee; color:#0b6d64; }
    .oa-field input:focus,.oa-field select:focus,.oa-field textarea:focus { border-color:#69b4a7; box-shadow:0 0 0 4px rgba(11,122,114,.13); }
    .oa-submit { border-color:#0b7770; background:linear-gradient(135deg,#0b7770,#169487); box-shadow:0 8px 20px rgba(11,122,114,.2); }
    .oa-submit:hover { background:linear-gradient(135deg,#075c59,#0b7770); }
    .oa-preview-chevron { background:#e7f4ee; color:#0b6d64; }
    <?php if ($overlatelseCustomerMode): ?>
    body.oa-kiosk-mode #main-content { max-width:760px; min-width:0; width:100%; }
    body.oa-kiosk-mode :is(.page-content,.oa-page,.oa-hero,.oa-hero > div,.oa-layout,.oa-main,.oa-card,.oa-signature) { min-width:0; max-width:100%; }
    body.oa-kiosk-mode :is(.oa-page,.oa-card,.oa-hero,.oa-kiosk-notice,.oa-kiosk-error) { overflow-wrap:anywhere; }
    body.oa-kiosk-mode .oa-page { padding-bottom:0; }
    body.oa-kiosk-mode .oa-form-actions .oa-submit { position:static; width:100%; min-height:60px; margin:0; }
    body.oa-kiosk-mode .oa-signature-canvas { width:100%; max-width:100%; min-height:240px; }
    body.oa-kiosk-mode .oa-hero h2 { font-size:clamp(1.65rem,4.2vw,2.45rem); line-height:1.2; }
    body.oa-kiosk-mode .oa-hero p { font-size:1.12rem; line-height:1.55; }
    body.oa-kiosk-mode .oa-card { padding:clamp(20px,3vw,30px); margin-bottom:18px; }
    body.oa-kiosk-mode .oa-card-head { gap:15px; margin-bottom:20px; }
    body.oa-kiosk-mode .oa-step { flex-basis:44px; width:44px; height:44px; font-size:1rem; }
    body.oa-kiosk-mode .oa-card-head h3 { font-size:1.2rem; }
    body.oa-kiosk-mode .oa-card-head p { font-size:1rem; line-height:1.5; }
    body.oa-kiosk-mode .oa-label { margin-bottom:8px; font-size:1rem; line-height:1.4; }
    body.oa-kiosk-mode .oa-field input:not([type=checkbox]):not([type=radio]), body.oa-kiosk-mode .oa-field select, body.oa-kiosk-mode .oa-field textarea { min-height:60px; padding:14px 15px; font-size:1.15rem!important; line-height:1.4; }
    body.oa-kiosk-mode .oa-field textarea { min-height:145px; }
    body.oa-kiosk-mode [hidden] { display:none!important; }
    body.oa-kiosk-mode .oa-form-actions { display:grid; grid-template-columns:minmax(0,1fr); gap:14px; margin-top:22px; }
    body.oa-kiosk-mode .oa-form-actions p { font-size:.95rem; line-height:1.5; }
    body.oa-kiosk-mode .oa-submit { width:100%; min-height:66px; font-size:1.12rem; }
    body.oa-kiosk-mode .oa-signature { margin-top:20px; padding:18px; }
    body.oa-kiosk-mode .oa-signature-title { font-size:1.05rem; }
    body.oa-kiosk-mode .oa-signature-copy { font-size:1rem; line-height:1.5; }
    body.oa-kiosk-mode .oa-signature-canvas { height:240px; min-height:240px; }
    body.oa-kiosk-mode .oa-signature-disclaimer, body.oa-kiosk-mode .oa-sign-note { font-size:.9rem; line-height:1.5; }
    html.oa-kiosk-root, body.oa-kiosk-mode { overflow-x:hidden; overscroll-behavior-x:none; }
    @supports (overflow-x:clip) { html.oa-kiosk-root, body.oa-kiosk-mode { overflow-x:clip; } }
    body.oa-kiosk-mode { width:100%; min-width:0; background:linear-gradient(180deg,#f6faf7,#edf5f1); }
    body.oa-kiosk-mode #main-content { padding:clamp(12px,2.6vw,28px) max(12px,env(safe-area-inset-right)) calc(18px + env(safe-area-inset-bottom)) max(12px,env(safe-area-inset-left)); }
    @media (display-mode:standalone) { html.oa-kiosk-root.oa-kiosk-standalone:not(.oa-kiosk-zoomed) { touch-action:pan-y; } }
    @media print { .oa-hero,.oa-hero-actions,.oa-form-actions,.oa-main,.oa-page form,.oa-kiosk-notice { display:none!important; } }
    <?php endif; ?>
</style>

<div class="oa-page">
    <section class="oa-hero" aria-labelledby="oa-title">
        <div>
            <?php if ($overlatelseCustomerMode): ?>
                <p class="oa-hero-kicker"><span aria-hidden="true">◈</span> <?= ($portalLanguage ?? 'sv') === 'en' ? 'Transfer agreement · customer form' : 'Överlåtelseavtal · kundformulär' ?></p>
                <h2 id="oa-title"><?= $overlatelseCustomerDone ? (($portalLanguage ?? 'sv') === 'en' ? 'Thank you!' : 'Tack!') : (($portalLanguage ?? 'sv') === 'en' ? 'Complete the transfer agreement' : 'Fyll i överlåtelseavtalet') ?></h2>
                <?php if (!$overlatelseCustomerDone): ?>
                <p><?= ($portalLanguage ?? 'sv') === 'en' ? 'Fields marked * are required. Other fields are optional. In the final step, draw your signature.' : 'Fält märkta med * är obligatoriska. Övriga fält är frivilliga. I sista steget ritar du din signatur.' ?></p>
                <?php endif; ?>
            <?php else: ?>
                <p class="oa-hero-kicker"><span aria-hidden="true">◈</span> <?= ($portalLanguage ?? 'sv') === 'en' ? 'Transfer agreement · customer record' : 'Överlåtelseavtal · kundunderlag' ?></p>
                <?php if ($overlatelseEditMode): ?>
                    <h2 id="oa-title"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Edit transfer agreement' : 'Redigera överlåtelseavtal' ?></h2>
                    <p>Uppgifterna har hämtats från Historik. När du sparar skapas en ny PDF-version och den tidigare PDF:en behålls. Den sparade signaturen visas; bekräfta den igen eller rensa och rita om.</p>
                <?php elseif ($overlatelseEditError !== ''): ?>
                    <h2 id="oa-title"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Transfer agreement cannot be edited' : 'Överlåtelseavtalet kan inte redigeras' ?></h2>
                    <p><?= h($overlatelseEditError) ?></p>
                <?php else: ?>
                    <h2 id="oa-title"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Create customer record for transfer agreement' : 'Skapa kundunderlag för överlåtelseavtal' ?></h2>
                    <p>Fyll i kund- och fordonsuppgifterna för <?= h($overlatelseBolagLabel) ?> och låt kunden rita sin signatur på skärmen. Vi placerar dem på bolagets originalavtal. Verkstadsuppgifter lämnas tomma så att ni kan komplettera dem.</p>
                    <small class="oa-device-instructions">Kundläget är responsivt för moderna telefoner och surfplattor. iPhone/iPad: Safari → Dela → Lägg till på hemskärmen; Android: Chrome → ⋮ → Installera app eller Lägg till på startskärmen. Starta från ikonen för fristående vy.</small>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php if (!$overlatelseCustomerMode): ?>
            <div class="oa-hero-actions">
                <?php if ($overlatelseEditAttempted): ?><a class="btn btn-outline" href="?tab=archive"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Back to History' : 'Tillbaka till Historik' ?></a><?php endif; ?>
                <a class="btn btn-main" href="./overlatelseavtal-kund.php" target="_blank" rel="noopener">Öppna kundläge på mobil eller surfplatta ↗</a>
                <?php if ($overlatelsePreviewAvailable): ?>
                    <button class="btn btn-outline oa-preview-toggle" type="button" id="oa-preview-toggle" aria-controls="oa-preview-details" aria-expanded="true" hidden><?= ($portalLanguage ?? 'sv') === 'en' ? 'View PDF preview' : 'Visa PDF-förhandsvisning' ?></button>
                <?php endif; ?>
                <?php if ($overlatelseTemplateExists): ?>
                    <a class="btn btn-outline" href="<?= h($overlatelseViewOriginal) ?>" target="_blank" rel="noopener"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Open fillable PDF ↗' : 'Öppna ifyllbar PDF ↗' ?></a>
                    <a class="btn btn-outline" href="<?= h($overlatelseDownloadOriginal) ?>"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Download original' : 'Ladda ned original' ?></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if (!$overlatelseCustomerMode && !$overlatelseCustomerDone): ?>
        <nav class="oa-subtabs" aria-label="Försäkringsbolag">
            <?php foreach ($overlatelseBolag as $key => $meta): ?>
                <a class="oa-subtab <?= $overlatelseActiveBolag === $key ? 'active' : '' ?>" href="?tab=overlatelseavtal&amp;bolag=<?= rawurlencode($key) ?>"<?= $overlatelseActiveBolag === $key ? ' aria-current="page"' : '' ?>><?= h($meta[($portalLanguage ?? 'sv') === 'en' ? 'en' : 'sv']) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <?php if (!$overlatelseCustomerMode): ?>
        <div class="oa-kiosk-notice" id="oa-sign-later-help" role="note">
            <strong><?= ($portalLanguage ?? 'sv') === 'en' ? 'Save here – sign on another device' : 'Spara här – signera på en annan enhet' ?></strong>
            <p><?= ($portalLanguage ?? 'sv') === 'en' ? 'Complete the required details and choose Save – sign later without drawing a signature. Sign in to the same portal on the other device, open History, find the registration number and choose Open for signing. The unsigned copy is not emailed. A connection is required.' : 'Fyll i de obligatoriska uppgifterna och välj Spara – signera senare utan att rita en signatur. Logga in i samma portal på den andra enheten, öppna Historik, sök registreringsnumret och välj Öppna för signering. Den osignerade kopian mejlas inte. Nätanslutning krävs.' ?></p>
            <a class="btn btn-outline" href="?tab=archive"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Find saved agreement in History' : 'Hitta sparad överlåtelseavtal i Historik' ?></a>
        </div>
    <?php endif; ?>
    <?php if ($overlatelseCustomerMode && $overlatelseCustomerError !== ''): ?>
        <div class="oa-kiosk-error" role="alert" aria-live="assertive"><?= h($overlatelseCustomerError) ?></div>
    <?php endif; ?>

    <?php if ($overlatelseCustomerMode && $overlatelseCustomerDone): ?>
        <div class="oa-kiosk-notice<?= ($overlatelseMailStatus === 'failed' || $overlatelsePdfTextFitWarning) ? ' is-warning' : '' ?>" id="oa-kiosk-notice" role="status" aria-live="polite">
            <strong><?= ($portalLanguage ?? 'sv') === 'en' ? 'The form has been submitted' : 'Överlåtelseavtalet är inskickat' ?></strong>
            <?php if ($overlatelsePdfTextFitWarning): ?>
                <p>En eller flera textrutor i PDF:en använder text mindre än 5 pt. Be personalen kontrollera att den går att läsa innan den används.</p>
            <?php endif; ?>
            <?php if ($overlatelseMailStatus === 'failed'): ?>
                <p>Uppgifterna och PDF:en är sparade, men e-postaviseringen kunde inte skickas. Meddela personalen så att de kan kontrollera e-poststatusen och vid behov försöka igen.</p>
            <?php else: ?>
                <p><?= ($portalLanguage ?? 'sv') === 'en' ? 'Tell the staff that you are finished.' : 'Meddela personalen att du är klar.' ?></p>
            <?php endif; ?>
            <a class="btn btn-outline" href="./overlatelseavtal-kund.php"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Start a new form' : 'Starta ny blankett' ?></a>
        </div>
    <?php elseif (!$overlatelseCustomerMode && $overlatelseEditMode && $overlatelseMailStatus === 'deferred' && $overlatelsePdfValid): ?>
        <section class="oa-success" role="status" aria-live="polite">
            <div class="oa-success-mark" aria-hidden="true">✓</div>
            <div>
                <h3><?= ($portalLanguage ?? 'sv') === 'en' ? 'Changes saved – still awaiting signature' : 'Ändringar sparade – väntar på signering' ?></h3>
                <p><?= ($portalLanguage ?? 'sv') === 'en' ? 'A new unsigned PDF version has been saved and nothing was emailed. Open the same record from History on the other signed-in device to draw the signature.' : 'En ny osignerad PDF-version har sparats och inget mejl har skickats. Öppna samma post från Historik på den andra inloggade enheten för att rita signaturen.' ?></p>
                <div class="oa-success-actions"><a class="btn btn-main" href="?tab=archive"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Go to History to sign' : 'Till Historik för signering' ?></a></div>
            </div>
        </section>
    <?php elseif (!$overlatelseCustomerMode && !$overlatelseEditMode && $overlatelsePdfValid): ?>
        <section class="oa-success" role="status" aria-live="polite">
            <div class="oa-success-mark" aria-hidden="true">✓</div>
            <div>
                <h3><?= $overlatelseMailStatus === 'deferred' ? 'Sparad – väntar på signering' : ($overlatelseWasUpdated ? 'Överlåtelseavtalet är uppdaterat' : 'Kundunderlaget är klart') ?></h3>
                <?php if ($overlatelseWasUpdated): ?>
                    <p>En ny PDF-version har skapats. Den tidigare versionen finns kvar under äldre versioner i Historik.</p>
                <?php endif; ?>
                <?php if ($overlatelsePdfTextFitWarning): ?>
                    <div class="oa-text-fit-warning" role="alert">
                        <strong>Kontrollera PDF:en — text under 5 pt</strong>
                        <p>Ett eller flera fält behövde mindre text för att rymmas. Kontrollera läsbarheten innan PDF:en används. Vid behov kan underlaget redigeras från Historik och en ny version skapas.</p>
                        <?php if ($overlatelsePdfTextFitFields): ?><p>Kontrollera dessa textrutor: <strong><?= h(implode(', ', $overlatelsePdfTextFitFields)) ?></strong>.</p><?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($overlatelseMailStatus === 'deferred'): ?>
                    <p>Överlåtelseavtalet är sparat utan signatur och inget mejl har skickats. Logga in på den andra enheten och välj Historik → Öppna för signering. Samma post får en ny PDF-version när kunden har signerat; den osignerade versionen finns kvar.</p>
                    <a class="btn btn-main" href="?tab=archive">Till Historik för signering</a>
                <?php elseif ($overlatelseSignatureStatus === 'drawn'): ?>
                    <p>Kund- och fordonsuppgifterna samt kundens ritade signatur finns på en kopia av <?= h($overlatelseBolagLabel) ?>-avtalet. Verkstadsuppgifterna återstår att fylla i.</p>
                <?php elseif ($overlatelseSignatureStatus === 'missing'): ?>
                    <p>Kund- och fordonsuppgifterna finns på en kopia av <?= h($overlatelseBolagLabel) ?>-avtalet utan ritad signatur. Skriv ut PDF:en och låt kunden skriva under för hand innan avtalet används. Verkstadsuppgifterna återstår också att fylla i.</p>
                <?php else: ?>
                    <p>Kund- och fordonsuppgifterna finns på en kopia av <?= h($overlatelseBolagLabel) ?>-avtalet. Kontrollera PDF:en och komplettera verkstadsuppgifterna innan den används.</p>
                <?php endif; ?>
                <div class="oa-success-actions">
                    <a class="btn btn-main" href="?view_file=<?= rawurlencode($overlatelsePdf) ?>" target="_blank" rel="noopener"><?= ($portalLanguage ?? 'sv') === 'en' ? 'View completed PDF' : 'Visa ifylld PDF' ?></a>
                    <a class="btn btn-outline" href="?download_file=<?= rawurlencode($overlatelsePdf) ?>"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Download PDF' : 'Ladda ned PDF' ?></a>
                    <button type="button" class="btn btn-outline" id="oa-print-pdf"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Print' : 'Skriv ut' ?></button>
                </div>
                <?php if ($overlatelseMailStatus === 'sent'): ?>
                    <p style="margin-top:9px">E-posttransporten accepterade utskicket till den av admin valda mottagaren. Det bekräftar inte vidarebefordran eller leverans till inkorgen.</p>
                <?php elseif ($overlatelseMailStatus === 'failed'): ?>
                    <p class="oa-mail-note"><?php if ($overlatelseEmailRetryResult === 'failed'): ?>Omförsöket kunde inte skickas.<?php else: ?>PDF:en är sparad, men e-postaviseringen kunde inte skickas.<?php endif; ?> Kontrollera E-poststatus för transport och teknisk felkod. En ny knapptryckning gör ett nytt försök med samma PDF.</p>
                    <?php if ($overlatelseEmailRecordId !== '' && !$overlatelseEmailRetryPending): ?>
                        <form class="oa-email-retry" method="post" action="<?= h('?tab=overlatelseavtal&pdf=' . rawurlencode($overlatelsePdf)) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="retry_overlatelse_email">
                            <input type="hidden" name="record_id" value="<?= h($overlatelseEmailRecordId) ?>">
                            <input type="hidden" name="retry_token" value="<?= h($overlatelseEmailRetryToken) ?>">
                            <p>Skicka om den redan skapade PDF:en. Mottagaren är vald av admin; ingen kundkopia skickas. Varje sidvisning ger en engångsåtgärd, så dubbeltryck på samma knapp ger inte två nya försök.</p>
                            <button class="btn btn-main" type="submit" <?= empty($csrfReady) || $overlatelseEmailRetryToken === '' ? 'disabled' : '' ?>>Försök skicka igen till den av admin valda mottagaren</button>
                        </form>
                    <?php endif; ?>
                <?php elseif ($overlatelseMailStatus === 'pending'): ?>
                    <p class="oa-mail-note">Utskickets status kunde inte sparas säkert eller ett annat försök pågår. Kontrollera inkorgen och e-poststatusen innan ni försöker igen. Ingen faktisk leverans kan bekräftas av transportens svar.</p>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!$overlatelseCustomerDone): ?>
    <div class="oa-layout">
        <div class="oa-main">
            <button type="button" class="btn btn-outline oa-mobile-voice-shortcut" id="oa-open-voice" aria-controls="oa-voice-panel" aria-expanded="false"><svg class="oa-voice-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21M9 21h6"/></svg><?= ($portalLanguage ?? 'sv') === 'en' ? 'Voice input' : 'Röstinmatning' ?></button>
            <?php if ($overlatelseTextFitConfirmationRequired): ?>
                <div class="oa-text-fit-warning" role="alert" aria-live="assertive">
                    <strong><?= ($portalLanguage ?? 'sv') === 'en' ? 'Confirm before creating or sending the PDF' : 'Bekräfta innan PDF skapas eller skickas' ?></strong>
                    <p><?= h(is_string($portalOverlatelseTextFitMessage ?? null) && $portalOverlatelseTextFitMessage !== '' ? $portalOverlatelseTextFitMessage : 'PDF-förhandskontrollen visar att text behöver vara mindre än 5 pt. Ingen PDF har sparats eller skickats.') ?> Uppgifterna är kvar i formuläret. Du kan ändra dem nu eller uttryckligen fortsätta med knappen nedan.</p>
                </div>
            <?php endif; ?>
            <div class="oa-progress" aria-live="polite" style="margin:0 0 15px;padding:12px 15px;border:1px solid #dce7eb;border-radius:12px;background:#fff">
                <div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:8px;color:#526774;font-size:.75rem;font-weight:700"><span><?= ($portalLanguage ?? 'sv') === 'en' ? 'Required information' : 'Obligatoriska uppgifter' ?></span><span id="oa-progress-text">0 %</span></div>
                <div style="height:6px;overflow:hidden;border-radius:99px;background:#edf2f4"><div id="oa-progress-bar" style="width:0;height:100%;border-radius:inherit;background:linear-gradient(90deg,#16728a,#39a2b5);transition:width .18s"></div></div>
            </div>

            <form id="oa-form" data-validation-error="<?= $overlatelseValidationError ? '1' : '0' ?>" data-signature-required="<?= $overlatelseCustomerMode || $overlatelseAwaitingSignature ? '1' : '0' ?>" method="post" action="<?= h($overlatelseCustomerMode ? './overlatelseavtal-kund.php' : '?tab=overlatelseavtal') ?>" autocomplete="<?= $overlatelseCustomerMode ? 'off' : 'on' ?>">
                <input type="hidden" name="action" value="generate_overlatelseavtal">
                <input type="hidden" name="form_version" value="overlatelse-customer-v1">
                <input type="hidden" name="overlatelse_submission_token" value="<?= h($overlatelseSubmissionToken) ?>">
                <input type="hidden" name="o[bolag]" value="<?= h($overlatelseActiveBolag) ?>">
                <?php if ($overlatelseEditMode): ?>
                    <input type="hidden" name="edit_id" value="<?= h($overlatelseEditId) ?>">
                    <input type="hidden" name="edit_source_file" value="<?= h($overlatelseEditSourceFile) ?>">
                <?php endif; ?>
                <?= csrf_field() ?>
                <?php if ($overlatelseTextFitConfirmationRequired): ?>
                    <input type="hidden" name="confirm_small_text" value="1">
                <?php endif; ?>

                <details class="oa-voice" id="oa-voice-panel">
                    <summary><svg class="oa-voice-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21M9 21h6"/></svg><?= ($portalLanguage ?? 'sv') === 'en' ? 'Voice input for form fields' : 'Röstinmatning för formulärfält' ?></summary>
                    <div class="oa-register-body" style="display:block">
                        <p class="oa-help"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Dictate in Swedish, finish with “slut” or “färdigt”. Text fills the selected field.' : 'Diktera på svenska, avsluta med ”slut” eller ”färdigt”. Texten fylls i det valda fältet.' ?></p>
                        <div class="oa-voice-cmd-group">
                            <strong><?= ($portalLanguage ?? 'sv') === 'en' ? 'Commands' : 'Kommandon' ?></strong>
                            <p class="oa-help"><?= ($portalLanguage ?? 'sv') === 'en' ? '“slut” / “färdigt” finish · “rensa” clear · “avbryt” cancel' : '”slut” / ”färdigt” avsluta · ”rensa” rensa · ”avbryt” avbryt' ?></p>
                        </div>
                        <button type="button" class="btn btn-outline" id="oa-voice-sound-toggle" aria-pressed="true"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Sound cues on' : 'Ljudsignaler på' ?></button>
                        <label for="oa-voice-target"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Which field should the voice text go into?' : 'Vilket fält ska rösttexten gå till?' ?></label>
                        <select id="oa-voice-target">
                            <option value="oa-namn"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Name and address' : 'Namn och adress' ?></option>
                            <option value="oa-personnr"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Personal / company ID number' : 'Personnummer / org-nummer' ?></option>
                            <option value="oa-telefon"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Phone number' : 'Telefonnummer' ?></option>
                            <option value="oa-epost"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Email address' : 'E-postadress' ?></option>
                            <option value="oa-regnr"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Registration number' : 'Registreringsnummer' ?></option>
                            <option value="oa-modell"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Make and model' : 'Fabrikat och modell' ?></option>
                            <option value="oa-skadenr"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Damage number' : 'Skadenummer' ?></option>
                            <option value="oa-forsakringsnr"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Insurance number' : 'Försäkringsnummer' ?></option>
                            <option value="oa-namnfortydligande"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Name clarification' : 'Namnförtydligande' ?></option>
                        </select>
                        <label for="oa-voice-transcript"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Recognized text (editable) · Ctrl+Enter applies it' : 'Uppfattad text (kan redigeras) · Ctrl+Enter använder det' ?></label>
                        <textarea id="oa-voice-transcript" maxlength="1000" placeholder="<?= ($portalLanguage ?? 'sv') === 'en' ? 'Exempel: John Smith, Stokgatan 12, 123 45 Stockholm' : 'Exempel: John Smith, Stokgatan 12, 123 45 Stockholm' ?>"></textarea>
                        <p id="oa-voice-heard" class="oa-help" aria-live="off" hidden></p>
                        <p id="oa-voice-status" role="status" aria-live="polite" class="oa-help"></p>
                        <button class="btn btn-outline" type="button" id="oa-voice-start"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Start voice input' : 'Starta röstinmatning' ?></button>
                        <button class="btn btn-outline" type="button" id="oa-voice-stop" hidden><?= ($portalLanguage ?? 'sv') === 'en' ? 'Stop and review' : 'Stoppa och granska' ?></button>
                        <button class="btn btn-outline" type="button" id="oa-voice-cancel" hidden><?= ($portalLanguage ?? 'sv') === 'en' ? 'Cancel recording' : 'Avbryt inspelning' ?></button>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
                            <button type="button" class="btn btn-main" id="oa-voice-apply"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Apply to field' : 'Använd i fält' ?></button>
                            <button type="button" class="btn btn-outline" id="oa-voice-clear"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Clear text' : 'Rensa text' ?></button>
                        </div>
                    </div>
                </details>

                <?php if (!$overlatelseCustomerMode): ?>
                <section class="oa-card" aria-labelledby="oa-verkstad-heading">
                    <div class="oa-card-head"><span class="oa-step">0</span><div><h3 id="oa-verkstad-heading"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Workshop details' : 'Verkstadsuppgifter' ?></h3><p><?= ($portalLanguage ?? 'sv') === 'en' ? 'Pre-filled from the company settings and printed on the agreement as-is. Not editable here.' : 'Förifyllda från företagsinställningarna och skrivs på avtalet som de är. Ej redigerbara här.' ?></p></div></div>
                    <div class="oa-grid">
                        <div class="oa-field">
                            <label class="oa-label" for="oa-company-name"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Company name' : 'Företagsnamn' ?></label>
                            <input id="oa-company-name" type="text" readonly value="<?= h($overlatelseCompanyName) ?>" class="oa-readonly">
                        </div>
                        <div class="oa-field">
                            <label class="oa-label" for="oa-company-orgnr"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Organisation number' : 'Organisationsnummer' ?></label>
                            <input id="oa-company-orgnr" type="text" readonly value="<?= h($overlatelseCompanyOrgnr) ?>" class="oa-readonly">
                        </div>
                    </div>
                </section>
                <?php endif; ?>

                <section class="oa-card" aria-labelledby="oa-kund-heading">
                    <div class="oa-card-head"><span class="oa-step">1</span><div><h3 id="oa-kund-heading"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Customer details' : 'Kunduppgifter' ?></h3><p><?= ($portalLanguage ?? 'sv') === 'en' ? 'Enter the details exactly as they should appear on the agreement.' : 'Ange uppgifterna precis som de ska stå på avtalet.' ?></p></div></div>
                    <div class="oa-grid">
                        <div class="oa-field skade-field-wide">
                            <label class="oa-label" for="oa-namn"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Name, address, postal code and city' : 'Namn, adress, postnummer och ort' ?> <span class="oa-required">*</span></label>
                            <textarea id="oa-namn" name="o[namn_adress]" maxlength="250" autocomplete="<?= $overlatelseCustomerMode ? 'off' : 'street-address' ?>" required><?= $overlatelseText('namn_adress') ?></textarea>
                        </div>
                        <div class="oa-field">
                            <label class="oa-label" for="oa-personnr"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Personal / company identification number' : 'Personnummer / organisationsnummer' ?> <span class="oa-required">*</span></label>
                            <input id="oa-personnr" name="o[person_orgnr]" inputmode="numeric" maxlength="40" autocomplete="off" required value="<?= $overlatelseText('person_orgnr') ?>">
                        </div>
                        <?php if ($overlatelseActiveBolag !== 'trygg-hansa'): ?>
                        <div class="oa-field">
                            <label class="oa-label" for="oa-telefon">Telefonnummer <?php if ($overlatelseCustomerMode): ?><span class="oa-required">*</span><?php else: ?><small><?= ($portalLanguage ?? 'sv') === 'en' ? '(optional)' : '(frivilligt)' ?></small><?php endif; ?></label>
                            <input id="oa-telefon" name="o[telefon]" type="tel" inputmode="numeric" maxlength="40" autocomplete="<?= $overlatelseCustomerMode ? 'off' : 'tel' ?>" <?= $overlatelseCustomerMode ? 'required' : '' ?> value="<?= $overlatelseText('telefon') ?>">
                        </div>
                        <?php endif; ?>
                        <?php if ($overlatelseActiveBolag !== 'trygg-hansa'): ?>
                        <div class="oa-field oa-field-wide">
                            <label class="oa-label" for="oa-epost"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Email address' : 'E-postadress' ?> <small><?= ($portalLanguage ?? 'sv') === 'en' ? '(optional)' : '(frivillig)' ?></small></label>
                            <input id="oa-epost" name="o[epost]" type="email" inputmode="email" maxlength="254" autocomplete="<?= $overlatelseCustomerMode ? 'off' : 'email' ?>" value="<?= $overlatelseText('epost') ?>">
                        </div>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="oa-card" aria-labelledby="oa-fordon-heading">
                    <div class="oa-card-head"><span class="oa-step">2</span><div><h3 id="oa-fordon-heading"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Vehicle and agreement' : 'Fordon och avtal' ?></h3><p><?= ($portalLanguage ?? 'sv') === 'en' ? 'The details are copied to the vehicle fields on the agreement.' : 'Uppgifterna förs över till fordonets fält på avtalet.' ?></p></div></div>
                    <div class="oa-grid">
                        <div class="oa-field">
                            <label class="oa-label" for="oa-regnr"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Registration number' : 'Registreringsnummer' ?> <span class="oa-required">*</span></label>
                            <input id="oa-regnr" name="o[regnr]" type="text" maxlength="12" pattern="[A-Za-z0-9 -]{2,12}" inputmode="text" autocapitalize="characters" autocomplete="off" autocorrect="off" spellcheck="false" required value="<?= $overlatelseText('regnr') ?>">
                            <small class="oa-help"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Example: ABC123. Letters are capitalized and spaces are removed automatically.' : 'Exempel: ABC123. Bokstäver blir versaler och mellanslag tas bort automatiskt.' ?></small>
                        </div>
                        <?php if ($overlatelseActiveBolag !== 'trygg-hansa'): ?>
                        <div class="oa-field">
                            <label class="oa-label" for="oa-modell"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Make and model' : 'Fabrikat och modell' ?> <span class="oa-required">*</span></label>
                            <input id="oa-modell" name="o[modell]" maxlength="70" required value="<?= $overlatelseText('modell') ?>">
                        </div>
                        <?php endif; ?>
                        <?php if ($overlatelseActiveBolag !== 'trygg-hansa'): ?>
                        <div class="oa-field">
                            <label class="oa-label" for="oa-avtalsdatum">Avtalsdatum <?php if ($overlatelseAdminCanOmitAgreementDate || $overlatelseActiveBolag === 'lansforsakringar'): ?><small>(frivilligt)</small><?php else: ?><span class="oa-required">*</span><?php endif; ?></label>
                            <div style="display:flex;align-items:stretch;gap:8px">
                                <input id="oa-avtalsdatum" name="o[avtalsdatum]" type="text" inputmode="<?= $overlatelseCustomerMode ? 'numeric' : 'text' ?>" maxlength="32" autocomplete="off" placeholder="2026-03-21, 21.03.2026 eller 260321" <?= ($overlatelseAdminCanOmitAgreementDate || $overlatelseActiveBolag === 'lansforsakringar') ? '' : 'required' ?> value="<?= $overlatelseText('avtalsdatum') ?>">
                                <div class="skade-calendar-trigger">
                                    <svg viewBox="0 0 24 24" width="21" height="21" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"></path></svg>
                                    <input class="skade-calendar-input" id="oa-avtalsdatum-picker" type="date" aria-label="Välj avtalsdatum i kalendern" tabindex="0" value="<?= $overlatelseText('avtalsdatum') ?>">
                                </div>
                            </div>
                            <small class="oa-help"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Enter six or eight digits, or pick a date in the calendar.' : 'Skriv sex eller åtta siffror, eller välj i kalendern.' ?></small>
                        </div>
                        <?php endif; ?>
                        <?php if ($overlatelseActiveBolag === 'trygg-hansa'): ?>
                        <div class="oa-field">
                            <label class="oa-label" for="oa-skadenr"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Insurance / claim number' : 'Försäkrings- / skadenummer' ?> <small><?= ($portalLanguage ?? 'sv') === 'en' ? '(optional)' : '(valfritt)' ?></small></label>
                            <input id="oa-skadenr" name="o[skadenummer]" maxlength="80" value="<?= $overlatelseText('skadenummer') ?>">
                        </div>
                        <div class="oa-field">
                            <label class="oa-label" for="oa-forsakringsnr"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Insurance policy number' : 'Försäkringsnummer' ?> <small><?= ($portalLanguage ?? 'sv') === 'en' ? '(optional)' : '(valfritt)' ?></small></label>
                            <input id="oa-forsakringsnr" name="o[forsakringsnummer]" maxlength="40" value="<?= $overlatelseText('forsakringsnummer') ?>">
                        </div>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="oa-card" aria-label="<?= h($overlatelseCustomerMode ? 'Bekräfta uppgifter' : 'Skapa kundunderlag') ?>">
                    <div class="oa-card-head"><span class="oa-step" aria-hidden="true">✓</span><div><h3><?= $overlatelseCustomerMode ? 'Bekräfta uppgifterna' : 'Skapa kundunderlaget' ?></h3><p><?= $overlatelseCustomerMode ? 'Kontrollera att uppgifterna är riktiga. Rita din signatur och bekräfta innan du skickar.' : 'Verkstadsuppgifter lämnas utanför kundinmatningen och kompletteras av er.' ?></p></div></div>
                    <div class="oa-signature" id="oa-signing-area" aria-labelledby="oa-signature-title">
                        <p class="oa-signature-title" id="oa-signature-title"><?= $overlatelseCustomerMode ? 'Din digitala signatur' : 'Kundens digitala signatur' ?> <?php if ($overlatelseCustomerMode): ?><span class="oa-required">*</span><?php else: ?><small><?= ($portalLanguage ?? 'sv') === 'en' ? '(optional)' : '(frivillig)' ?></small><?php endif; ?></p>
                        <p class="oa-signature-copy"><?= $overlatelseCustomerMode ? 'Skriv din namnteckning med finger eller Apple Pencil och lämna lite luft till rutans kanter. Tryck på Rensa signatur om du vill börja om.' : 'Låt kunden skriva sin signatur med finger eller penna och lämna lite luft till rutans kanter. Lämna rutan tom för utskrift och handskriven underskrift.' ?></p>
                        <canvas id="oa-signature-pad" class="oa-signature-canvas" width="1600" height="460" role="img" aria-label="<?= h($overlatelseCustomerMode ? 'Rita din signatur här' : 'Rita kundens signatur här') ?>" tabindex="0"></canvas>
                        <noscript><small class="oa-help"><?= $overlatelseCustomerMode ? 'Digital signering kräver JavaScript. Be personalen om hjälp.' : 'Ritning kräver JavaScript. Ni kan ändå skapa PDF:en utan digital signatur och låta kunden skriva under utskriften för hand.' ?></small></noscript>
                        <input type="hidden" name="o[signature_png]" id="oa-signature-png" value="<?= $overlatelseText('signature_png') ?>">
                        <div class="oa-signature-tools">
                            <button class="btn btn-outline" type="button" id="oa-signature-clear"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Clear signature' : 'Rensa signatur' ?></button>
                            <span class="oa-signature-status" id="oa-signature-status" aria-live="polite"><?= ($portalLanguage ?? 'sv') === 'en' ? 'No signature yet' : 'Ingen signatur ännu' ?></span>
                        </div>
                        <label class="oa-choice skade-signature-confirm" for="oa-signature-confirmed" style="display:flex;align-items:flex-start;gap:9px;min-width:0;padding:10px 11px;border:1px solid #e2e9ed;border-radius:11px;background:#fbfcfd;color:#344957;font-size:.82rem;line-height:1.35;cursor:pointer;margin-top:14px">
                            <input type="checkbox" name="o[signature_confirmed]" id="oa-signature-confirmed" value="1" <?= $overlatelseCustomerMode ? 'required' : '' ?> <?= $overlatelseChecked('signature_confirmed') ? 'checked' : '' ?>>
                            <span><?= $overlatelseCustomerMode ? 'Jag bekräftar att uppgifterna jag lämnar stämmer och att den ritade signaturen är min.' : ($overlatelseEditMode ? 'Jag bekräftar att den sparade signaturen tillhör kunden och att de ändrade uppgifterna är kontrollerade.' : 'Om du har ritat kundens signatur: bekräfta att uppgifterna stämmer och att signaturen är kundens.') ?> <?php if ($overlatelseCustomerMode): ?><span class="oa-required" aria-hidden="true">*</span><?php endif; ?></span>
                        </label>
                        <small class="oa-signature-disclaimer">Formuläruppgifterna och signaturen sparas i portalens privata lagring så personalen kan redigera överlåtelseavtalet. Gallringen körs vid en portalöppning (högst en kontroll per 24 timmar) när ett år har gått sedan senaste ändring, annars sedan skapandet; PDF-versionerna behålls. PDF:en skickas endast om admin har valt en mottagare. En ritad signatur verifierar inte identiteten via BankID.</small>
                    </div>
                    <?php if (!$overlatelseCustomerMode): ?>
                        <?php if ($overlatelseActiveBolag !== 'trygg-hansa'): ?>
                        <div class="oa-field" style="margin-top:14px">
                            <label class="oa-label" for="oa-signature-date">Påskrivet datum (frivilligt)</label>
                            <input id="oa-signature-date" name="o[signature_date]" type="date" maxlength="10" autocomplete="off" value="<?= h($overlatelseText('signature_date')) ?>">
                            <small class="oa-help">Välj det datum då avtalet skrevs under. Lämna tomt om det inte är påskrivet — PDF:ens datumruta förblir då tom. Om en ritad signatur finns sätts dagens datum automatiskt.</small>
                        </div>
                        <?php endif; ?>
                        <div class="oa-field" style="margin-top:14px">
                            <label class="oa-label" for="oa-namnfortydligande">Namnförtydligande <?php if ($overlatelseActiveBolag === 'trygg-hansa'): ?><span class="oa-required">*</span><?php else: ?><small><?= ($portalLanguage ?? 'sv') === 'en' ? '(optional)' : '(frivilligt)' ?></small><?php endif; ?></label>
                            <input id="oa-namnfortydligande" name="o[namnfortydligande]" maxlength="80" autocomplete="off" <?= $overlatelseActiveBolag === 'trygg-hansa' ? 'required' : '' ?> value="<?= h($overlatelseText('namnfortydligande')) ?>">
                            <small class="oa-help">Namnet i klar text under signaturen på avtalet. Syns i de mallarna som har en namnförtydligande-rad.</small>
                        </div>
                        <div style="display:flex;gap:10px;margin:13px 0 0;padding:11px 12px;border-radius:10px;background:#f3f7f8;color:#536974;font-size:.74rem">
                            <span aria-hidden="true" style="flex:0 0 auto;color:#12718a;font-size:1rem">ⓘ</span>
                            <span>En ritad signatur placeras i avtalets underskriftsruta. Lämna den tom om ni vill skriva ut avtalet utan underskrift; påskrivet datum och verkstadsuppgifterna kan kompletteras efteråt.</span>
                        </div>
                    <?php endif; ?>
                    <div class="oa-form-actions">
                        <p><?= $overlatelseCustomerMode ? 'Kontrollera att allt är rätt innan du skickar uppgifterna.' : 'PDF:en sparas privat i arkivet. Loggen innehåller inte kund-, fordons- eller försäkringsuppgifter.' ?></p>
                        <?php if (!$overlatelseCustomerMode && !$overlatelseAwaitingSignature): ?>
                            <button class="btn btn-outline" id="oa-save-sign-later" type="submit" name="signature_intent" value="later" <?= empty($csrfReady) || $overlatelseEditError !== '' ? 'disabled' : '' ?>><?= ($portalLanguage ?? 'sv') === 'en' ? 'Save – sign later' : 'Spara – signera senare' ?></button>
                        <?php endif; ?>
                        <button class="btn btn-main oa-submit" type="submit" <?= $overlatelseAwaitingSignature ? 'name="signature_intent" value="sign"' : '' ?> <?= empty($csrfReady) || $overlatelseSubmissionBlocked || $overlatelseEditError !== '' ? 'disabled' : '' ?>><?= $overlatelseTextFitConfirmationRequired ? ($overlatelseCustomerMode ? 'Skicka ändå — texten är liten' : 'Fortsätt ändå — skapa PDF med liten text') : ($overlatelseCustomerMode ? 'Skicka överlåtelseavtalet' : ($overlatelseAwaitingSignature ? 'Signera och spara ny PDF' : ($overlatelseEditMode ? 'Spara ändringar och skapa ny PDF' : 'Skapa PDF för utskrift'))) ?> <span aria-hidden="true">→</span></button>
                    </div>
                </section>
            </form>
        </div>

        <?php if (!$overlatelseCustomerMode): ?>
        <aside class="oa-preview" aria-label="PDF-förhandsvisning">
            <details class="oa-preview-details" id="oa-preview-details" data-has-generated="<?= $overlatelsePdfValid ? '1' : '0' ?>" open>
                <summary class="oa-preview-head">
                    <span class="oa-preview-head-copy">
                        <h3><?= h($overlatelsePreviewTitle) ?></h3>
                        <p><?= h($overlatelsePreviewDescription) ?></p>
                    </span>
                    <span class="oa-preview-chevron" aria-hidden="true"></span>
                </summary>
                <div class="oa-preview-content">
                    <?php if ($overlatelsePreviewAvailable): ?>
                        <div class="oa-preview-links">
                            <a class="btn btn-main" href="<?= h($overlatelsePreviewUrl) ?>" target="_blank" rel="noopener"><?= $overlatelsePdfValid ? 'Öppna skapad PDF ↗' : 'Öppna original ↗' ?></a>
                            <a class="btn btn-outline" href="<?= h($overlatelsePreviewDownloadUrl) ?>"><?= $overlatelsePdfValid ? 'Ladda ned PDF' : 'Ladda ned original' ?></a>
                            <button type="button" class="btn btn-outline" id="oa-print-preview"><?= ($portalLanguage ?? 'sv') === 'en' ? 'Print' : 'Skriv ut' ?></button>
                            <?php if ($overlatelsePdfValid && $overlatelseTemplateExists): ?>
                                <a class="btn btn-outline" href="<?= h($overlatelseViewOriginal) ?>" target="_blank" rel="noopener"><?= ($portalLanguage ?? 'sv') === 'en' ? 'View original form' : 'Visa originalavtal' ?></a>
                            <?php endif; ?>
                        </div>
                        <iframe class="oa-pdf-frame" title="<?= h($overlatelsePdfValid ? 'Förhandsvisning av skapad överlåtelseavtal' : 'Förhandsvisning av originalavtal') ?>" src="<?= h($overlatelsePreviewUrl) ?>#toolbar=0&navpanes=0&view=FitH" loading="lazy"></iframe>
                        <div style="display:flex;gap:10px;margin:13px 0 0;padding:11px 12px;border-radius:10px;background:#f3f7f8;color:#536974;font-size:.74rem">
                            <span aria-hidden="true" style="flex:0 0 auto;color:#12718a;font-size:1rem">ⓘ</span>
                            <span>
                                <?php if ($overlatelsePdfValid): ?>
                                    Detta är den skapade kundkopian. Kontrollera uppgifterna och komplettera verkstadsfälten innan den används.
                                <?php else: ?>
                                    Originalavtalet visas före skapandet. Den skapade PDF:en visas här automatiskt när den har skapats.
                                <?php endif; ?>
                            </span>
                        </div>
                    <?php else: ?>
                        <div class="oa-preview-empty"><?= ($portalLanguage ?? 'sv') === 'en' ? 'The original PDF was not found in the configured template folder.' : 'Original-PDF:en hittades inte i den konfigurerade mallmappen.' ?></div>
                    <?php endif; ?>
                </div>
            </details>
        </aside>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<script nonce="<?= h($cspNonce ?? '') ?>">
(function () {
    'use strict';
    var progressFields = ['oa-namn', 'oa-personnr', 'oa-regnr'];
    <?php if ($overlatelseActiveBolag !== 'trygg-hansa'): ?>progressFields.push('oa-telefon'); progressFields.push('oa-modell');<?php if ($overlatelseActiveBolag !== 'lansforsakringar'): ?> progressFields.push('oa-avtalsdatum');<?php endif; ?><?php endif; ?>
    <?php if ($overlatelseActiveBolag === 'trygg-hansa'): ?>progressFields.push('oa-namnfortydligande');<?php endif; ?>
    var progressBar = document.getElementById('oa-progress-bar');
    var progressText = document.getElementById('oa-progress-text');
    function updateProgress() {
        var filled = 0;
        progressFields.forEach(function (id) {
            var el = document.getElementById(id);
            if (el && el.value && el.value.trim() !== '') filled++;
        });
        var pct = Math.round((filled / progressFields.length) * 100);
        if (progressBar) progressBar.style.width = pct + '%';
        if (progressText) progressText.textContent = pct + ' %';
    }
    document.querySelectorAll('#oa-form input, #oa-form textarea').forEach(function (el) {
        el.addEventListener('input', updateProgress);
        el.addEventListener('change', updateProgress);
    });
    updateProgress();

    // Signature pad: use the shared signature_pad.js API (TadegaSignaturePad.attach).
    var canvas = document.getElementById('oa-signature-pad');
    var signatureInput = document.getElementById('oa-signature-png');
    var signatureStatus = document.getElementById('oa-signature-status');
    var clearButton = document.getElementById('oa-signature-clear');
    function setSignatureStatus(text, state) {
        if (!signatureStatus) return;
        signatureStatus.textContent = text;
        if (state) signatureStatus.setAttribute('data-state', state);
    }
    function exportSignature() {
        if (!signaturePad || !signaturePad.context) return;
        // Scale the full signature down to fit server PNG limits instead of
        // cropping. The entire drawn signature is preserved and proportionally
        // resized — no ink is cut off at the edges.
        var targetWidth = Math.min(1600, Math.max(25, canvas.width));
        var targetHeight = Math.min(800, Math.max(20, canvas.height));
        var maxPixels = 1200000;
        var currentPixels = canvas.width * canvas.height;
        if (currentPixels > maxPixels) {
            var scale = Math.sqrt(maxPixels / currentPixels);
            targetWidth = Math.max(25, Math.round(targetWidth * scale));
            targetHeight = Math.max(20, Math.round(targetHeight * scale));
        }
        var png = signaturePad.serializeScaled(targetWidth, targetHeight);
        if (!png) {
            signatureInput.value = '';
            setSignatureStatus('Signaturen kunde inte läsas. Rensa rutan och försök igen.', 'error');
            updateProgress();
            return;
        }
        signatureInput.value = png;
        setSignatureStatus('Signerad');
        updateProgress();
    }
    var signaturePad = null;
    if (canvas && signatureInput && window.TadegaSignaturePad && typeof window.TadegaSignaturePad.attach === 'function') {
        signaturePad = window.TadegaSignaturePad.attach(canvas, {
            color: '#1a3f96',
            baseWidthCssPx: 2.6,
            speedThinBase: 1.18,
            speedThinRange: 0.42,
            background: null,
            onEnd: function () { exportSignature(); }
        });
    }
    if (signaturePad && signaturePad.context && signatureInput.value.indexOf('data:image/png;base64,') === 0) {
        var savedSignatureImage = new Image();
        savedSignatureImage.onload = function () {
            signaturePad.setBaseImage(savedSignatureImage);
            setSignatureStatus('Sparad signatur visas. Bekräfta att den fortfarande tillhör kunden, eller rensa och rita om.');
            updateProgress();
        };
        savedSignatureImage.onerror = function () {
            signaturePad.clear();
            signatureInput.value = '';
            setSignatureStatus('Den sparade signaturen kunde inte visas. Rita om den eller be personalen kontrollera posten.', 'error');
            updateProgress();
        };
        savedSignatureImage.src = signatureInput.value;
    }
    if (clearButton) {
        clearButton.addEventListener('click', function () {
            if (signaturePad) signaturePad.clear();
            signatureInput.value = '';
            setSignatureStatus('Ingen signatur ännu', 'error');
            updateProgress();
        });
    }

    var previewToggle = document.getElementById('oa-preview-toggle');
    if (previewToggle) {
        previewToggle.addEventListener('click', function () {
            var details = document.getElementById('oa-preview-details');
            if (details) {
                details.open = !details.open;
                previewToggle.setAttribute('aria-expanded', details.open ? 'true' : 'false');
            }
        });
    }

    // Voice input for form fields
    if (window.SharedVoiceFields && document.getElementById('oa-voice-start')) {
        // Mobile voice shortcut: open the panel and start dictation in one tap.
        var oaOpenVoice = document.getElementById('oa-open-voice');
        var oaVoicePanel = document.getElementById('oa-voice-panel');
        if (oaOpenVoice && oaVoicePanel) {
            oaOpenVoice.addEventListener('click', function () {
                oaVoicePanel.open = true;
                oaOpenVoice.setAttribute('aria-expanded', 'true');
                var startBtn = document.getElementById('oa-voice-start');
                if (startBtn && !startBtn.hidden && !startBtn.disabled) startBtn.click();
                if (oaVoicePanel.scrollIntoView) oaVoicePanel.scrollIntoView({ block: 'start' });
            });
            oaVoicePanel.addEventListener('toggle', function () {
                oaOpenVoice.setAttribute('aria-expanded', oaVoicePanel.open ? 'true' : 'false');
            });
        }
        window.__sharedVoiceLang = <?= json_encode(($portalLanguage ?? 'sv') === 'en' ? 'en' : 'sv', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var oaVoice = window.SharedVoiceFields.create({
            startBtnId: 'oa-voice-start',
            stopBtnId: 'oa-voice-stop',
            cancelBtnId: 'oa-voice-cancel',
            transcriptId: 'oa-voice-transcript',
            statusId: 'oa-voice-status',
            heardId: 'oa-voice-heard',
            soundToggleId: 'oa-voice-sound-toggle',
            applyBtnId: 'oa-voice-apply',
            clearBtnId: 'oa-voice-clear',
            targetSelectId: 'oa-voice-target',
            fields: [
                { id: 'oa-namn', label: '<?= ($portalLanguage ?? 'sv') === 'en' ? 'Name and address' : 'Namn och adress' ?>' },
                { id: 'oa-personnr', label: '<?= ($portalLanguage ?? 'sv') === 'en' ? 'Personal / company ID' : 'Personnummer / org-nummer' ?>' },
                { id: 'oa-telefon', label: '<?= ($portalLanguage ?? 'sv') === 'en' ? 'Phone' : 'Telefon' ?>' },
                { id: 'oa-epost', label: '<?= ($portalLanguage ?? 'sv') === 'en' ? 'Email' : 'E-post' ?>' },
                { id: 'oa-regnr', label: '<?= ($portalLanguage ?? 'sv') === 'en' ? 'Registration number' : 'Registreringsnummer' ?>' },
                { id: 'oa-modell', label: '<?= ($portalLanguage ?? 'sv') === 'en' ? 'Make and model' : 'Fabrikat och modell' ?>' },
                { id: 'oa-skadenr', label: '<?= ($portalLanguage ?? 'sv') === 'en' ? 'Damage number' : 'Skadenummer' ?>' },
                { id: 'oa-forsakringsnr', label: '<?= ($portalLanguage ?? 'sv') === 'en' ? 'Insurance number' : 'Försäkringsnummer' ?>' },
                { id: 'oa-namnfortydligande', label: '<?= ($portalLanguage ?? 'sv') === 'en' ? 'Name clarification' : 'Namnförtydligande' ?>' }
            ]
        });
    }
})();
</script>
<script src="<?= h($portalAssetEntry ?? './index.php') ?>?view_file=assets/invoice_voice.js&amp;v=<?= (string) (@filemtime(__DIR__ . '/../assets/invoice_voice.js') ?: '1') ?>"></script>
<script src="<?= h($portalAssetEntry ?? './index.php') ?>?view_file=assets/shared_voice_fields.js&amp;v=<?= (string) (@filemtime(__DIR__ . '/../assets/shared_voice_fields.js') ?: '1') ?>"></script>
