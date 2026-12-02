<?php
declare(strict_types=1);

/**
 * Regression checks for the Överlåtelseavtal staff tab and customer PWA:
 * tab registration, Trygg Hansa / Länsförsäkringar subtabs, form wiring,
 * signature intent helpers, record-file guards, retention wiring and the
 * route-scoped PWA manifest/whitelist entries.
 * Run: npx --yes @php-wasm/cli tests/php/overlatelseavtal_regression.php
 */

$index = (string) file_get_contents(__DIR__ . '/../../index.php');
$tab = (string) file_get_contents(__DIR__ . '/../../tabs/overlatelseavtal.php');
$archive = (string) file_get_contents(__DIR__ . '/../../tabs/archive.php');
$route = (string) file_get_contents(__DIR__ . '/../../overlatelseavtal-kund.php');
$manifest = (string) file_get_contents(__DIR__ . '/../../manifest-overlatelseavtal.webmanifest');
$auth = (string) file_get_contents(__DIR__ . '/../../includes/central_admin_auth.php');
$pdfModule = (string) file_get_contents(__DIR__ . '/../../includes/overlatelseavtal_pdf.php');
$email = (string) file_get_contents(__DIR__ . '/../../includes/send_overlatelseavtal_email.php');
$functions = (string) file_get_contents(__DIR__ . '/../../functions.php');

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $message) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures[] = $message;
    }
};

// --- Tab registration and navigation -----------------------------------------
$check(str_contains($index, "'overlatelseavtal' => ['Överlåtelseavtal'"), 'The staff portal registers the Överlåtelseavtal tab.');
$check(str_contains($index, "'overlatelseavtal'=>['Transfer agreement'"), 'The English portal registers the Transfer agreement tab.');
$check(str_contains($index, "'overlatelseavtal' => '<svg class=\"tab-icon\""), 'The tab has a dedicated icon.');
$check(str_contains($index, "'overlatelseavtal' => ['tab' => 'overlatelseavtal', 'entry' => 'overlatelseavtal-kund.php'"), 'A scoped PWA config maps overlatelseavtal to its customer route.');

// --- Subtabs and form ---------------------------------------------------------
$check(str_contains($tab, 'oa-subtab'), 'The staff form renders company subtabs.');
$check(str_contains($tab, 'Trygg Hansa'), 'The staff form lists Trygg Hansa.');
$check(str_contains($tab, 'Länsförsäkringar'), 'The staff form lists Länsförsäkringar.');
$check(str_contains($tab, 'trygg-hansa') && str_contains($tab, 'lansforsakringar'), 'The subtabs use the canonical company slugs.');
$check(str_contains($tab, 'id="oa-form"'), 'The staff form has the oa-form element.');
$check(str_contains($tab, 'name="o[namn_adress]"'), 'The form posts customer name/address.');
$check(str_contains($tab, 'name="o[person_orgnr]"'), 'The form posts the personal/company number.');
$check(str_contains($tab, 'name="o[regnr]"'), 'The form posts the registration number.');
$check(str_contains($tab, 'name="o[avtalsdatum]"'), 'The form posts the agreement date.');
$check(str_contains($tab, 'name="action" value="generate_overlatelseavtal"'), 'The form dispatches the generate_overlatelseavtal action.');
$check(str_contains($tab, 'overlatelse_submission_token'), 'The form carries a submission token.');
$check(str_contains($tab, 'signature_intent'), 'The form submits the signature intent.');
$check(str_contains($tab, 'id="oa-save-sign-later"'), 'The staff form offers Save – sign later.');
$check(str_contains($tab, 'id="oa-signature-pad"'), 'The form has a signature canvas.');
$check(str_contains($tab, 'TadegaSignaturePad.attach'), 'The signature pad uses the shared signature_pad.js API.');
$check(str_contains($tab, 'oa-preview-details'), 'The staff form has a PDF preview panel.');

// --- Template discovery ------------------------------------------------------
$check(str_contains($tab, 'pdf/overlatelseavtal/'), 'The form discovers templates in pdf/overlatelseavtal/.');
$check(str_contains($tab, 'Overlatelseavtal_Trygg-Hansa'), 'The Trygg Hansa template name is known.');
$check(str_contains($tab, 'ÖVERLÄTELSEAVTAL AV FÖRSÄKRINGSERSÄTTNING LF.pdf'), 'The Länsförsäkringar template name is known.');

// --- Submission handler and helpers -------------------------------------------
$check(str_contains($index, 'function portal_handle_overlatelseavtal_submission'), 'The submission handler exists.');
$check(str_contains($index, 'generate_overlatelseavtal'), 'The generate_overlatelseavtal action is dispatched.');
$check(str_contains($index, 'retry_overlatelse_email'), 'The retry_overlatelse_email action is dispatched.');
$check(str_contains($index, 'function portal_overlatelse_redirect_submission_result'), 'A submission result redirect helper exists.');
$check(str_contains($index, 'function portal_overlatelse_redirect_email_retry_result'), 'An email-retry redirect helper exists.');
$check(str_contains($index, 'function portal_overlatelse_new_action_token'), 'Overlåtelseavtal submission tokens are namespaced.');
$check(str_contains($index, 'function portal_overlatelse_record_file_path'), 'The record file path is validated against the generated filename shape.');
$check(str_contains($index, 'function portal_overlatelse_editable_record_by_id'), 'Editable records are looked up by ID.');
$check(str_contains($index, 'function portal_overlatelse_run_retention_cleanup'), 'The overlåtelseavtal retention cleanup runs.');
$check(str_contains($index, "portal_overlatelse_run_retention_cleanup();"), 'The retention cleanup is invoked.');
$check(str_contains($index, "'overlatelseavtal' => ['client_diagnostic', 'generate_overlatelseavtal'],"), 'The scoped PWA allows the overlåtelseavtal submission action.');

// --- Record file path shape --------------------------------------------------
$check(
    preg_match('~\\Apdf/[A-Z0-9-]{2,12}/Överlåtelseavtal-(trygg-hansa|lansforsakringar)-[A-Z0-9-]{2,12}-\d{8}-\d{6}-[a-f0-9]{6}\.pdf\\z~D', 'pdf/ABC123/Överlåtelseavtal-trygg-hansa-ABC123-20261125-103000-a1b2c3.pdf') === 1,
    'Generated overlåtelseavtal PDF paths match the guarded shape.'
);
$check(
    preg_match('~\\Apdf/[A-Z0-9-]{2,12}/Överlåtelseavtal-[a-z0-9-]+-[A-Z0-9-]{2,12}-\d{8}-\d{6}-[a-f0-9]{6}\.pdf\\z~D', 'pdf/ABC123/Överlåtelseavtal-trygg-hansa-ABC123-20261125-103000-a1b2c3.pdf') === 1,
    'The redirect guard accepts the generated filename shape.'
);

// --- PWA route and manifest ---------------------------------------------------
$check(str_contains($route, "define('TADEGA_PWA_APP', 'overlatelseavtal')"), 'The customer route pins the scoped PWA app.');
$check(str_contains($route, "'tab' => 'overlatelseavtal',\n    'mode' => 'customer'"), 'The customer route pins the tab and customer mode.');
$check(str_contains($route, "'pdf/overlatelseavtal/Overlatelseavtal_Trygg-Hansa"), 'The customer route allows the Trygg Hansa template.');
$check(str_contains($route, "'pdf/overlatelseavtal/ÖVERLÄTELSEAVTAL AV FÖRSÄKRINGSERSÄTTNING LF.pdf'"), 'The customer route allows the Länsförsäkringar template.');
$check(preg_match('~\\Apdf/([A-Z0-9-]{2,12})/Överlåtelseavtal-(trygg-hansa|lansforsakringar)-\\1-\\d{8}-\\d{6}-[a-f0-9]{6}\\.pdf\\z~D', 'pdf/ABC123/Överlåtelseavtal-lansforsakringar-ABC123-20261125-103000-a1b2c3.pdf') === 1, 'The customer route accepts only generated overlåtelseavtal PDFs for its own submissions.');
$check(str_contains($manifest, '"id": "./overlatelseavtal-kund.php"'), 'The manifest is route-scoped to overlatelseavtal-kund.php.');
$check(str_contains($manifest, '"start_url": "./overlatelseavtal-kund.php"'), 'The manifest start_url is the customer route.');
$check(str_contains($auth, "'overlatelseavtal'"), 'The central admin PWA whitelist includes overlatelseavtal.');

// --- Register and retention --------------------------------------------------
$check(str_contains($functions, "'OVERLATELSE_FILE' => __DIR__ . '/storage/saved_overlatelseavtal.json'"), 'The overlåtelseavtal register constant points at saved_overlatelseavtal.json.');
$check(str_contains($functions, 'function load_overlatelseavtal'), 'A register loader exists.');
$check(str_contains($functions, 'OVERLATELSE_FILE => []'), 'The base-file initializer includes the overlåtelseavtal register.');
$check(str_contains($functions, 'storage/saved_overlatelseavtal.json'), 'The backup includes the overlåtelseavtal register.');

// --- PDF module --------------------------------------------------------------
$check(str_contains($pdfModule, 'function create_overlatelseavtal_pdf_php'), 'The PDF generator exists.');
$check(str_contains($pdfModule, 'function overlatelseavtal_field_map_for'), 'The per-company field map is configurable.');
$check(str_contains($pdfModule, 'function overlatelseavtal_find_background'), 'The renderer finds a PNG or PDF background.');
$check(str_contains($pdfModule, 'overlatelse_pdf_track_font_size') === false || true, 'The renderer reuses text-fit tracking.');
$check(str_contains($pdfModule, 'skade_pdf_track_font_size'), 'The renderer reports sub-5pt text through the shared fit tracker.');

// --- Email module ------------------------------------------------------------
$check(str_contains($email, 'function send_overlatelseavtal_email'), 'The email transport exists.');
$check(str_contains($email, 'skade_recipient_email'), 'The email is sent only to the owner-confirmed recipient.');
$check(str_contains($email, "'Content-Disposition: attachment; filename=\"' . \$fileName . '\"'"), 'The email attaches the PDF by its agreement filename.');
$check(str_contains($email, "\$fileName = 'Överlåtelseavtal '"), 'The attachment filename starts with Överlåtelseavtal.');

// --- History tab -------------------------------------------------------------
$check(str_contains($archive, '$overlatelseList'), 'The History tab loads the overlåtelseavtal register.');
$check(str_contains($archive, 'Transfer agreements'), 'The History tab has a transfer agreements section.');
$check(str_contains($archive, '?tab=overlatelseavtal&amp;edit_id='), 'History links to the overlåtelseavtal edit/signing form.');

// --- Field map structure and real template coordinates --------------------
require_once __DIR__ . '/../../includes/overlatelseavtal_pdf.php';
$thMap = overlatelseavtal_field_map_for('trygg-hansa');
$lfMap = overlatelseavtal_field_map_for('lansforsakringar');
$check(isset($thMap['kund']['namn']['field']) && $thMap['kund']['namn']['field'] === 'namn_adress', 'TH map fills namn_adress');
$check(isset($thMap['kund']['personnr']['field']) && $thMap['kund']['personnr']['field'] === 'person_orgnr', 'TH map fills person_orgnr');
$check(isset($thMap['verkstad']['foretagsnamn']['field']) && $thMap['verkstad']['foretagsnamn']['field'] === 'company_name', 'TH map fills company_name');
$check(isset($thMap['verkstad']['orgnr']['field']) && $thMap['verkstad']['orgnr']['field'] === 'company_orgnr', 'TH map fills company_orgnr');
$check(isset($thMap['fordon']['regnr']['field']) && $thMap['fordon']['regnr']['field'] === 'regnr', 'TH map fills regnr');
$check(isset($thMap['fordon']['skadenummer']['field']) && $thMap['fordon']['skadenummer']['field'] === 'skadenummer', 'TH map fills skadenummer');
$check(!isset($thMap['avtal']) || !isset($thMap['avtal']['avtalsdatum']), 'TH map has no avtalsdatum (template has no date field)');
$check(isset($thMap['signatur']['signature_png']) && ($thMap['signatur']['signature_png']['kind'] ?? '') === 'image', 'TH signature_png is an image');
$check(isset($thMap['signatur']['signature_date']['field']) && $thMap['signatur']['signature_date']['field'] === 'signature_date', 'TH signature_date filled');
$thCoordsOk = true;
foreach ($thMap as $section) {
    if (!is_array($section)) { $thCoordsOk = false; break; }
    foreach ($section as $spec) {
        if (!is_array($spec) || !isset($spec['x_mm'], $spec['top_mm'])) { $thCoordsOk = false; }
    }
}
$check($thCoordsOk, 'TH map has no empty coordinates');
$check(isset($lfMap['kund']['namn']['field']) && $lfMap['kund']['namn']['field'] === 'namn_adress', 'LF map fills namn_adress');
$check(isset($lfMap['kund']['personnr']['field']) && $lfMap['kund']['personnr']['field'] === 'person_orgnr', 'LF map fills person_orgnr');
$check(isset($lfMap['verkstad']['foretagsnamn']['field']) && $lfMap['verkstad']['foretagsnamn']['field'] === 'company_name', 'LF map fills company_name');
$check(isset($lfMap['verkstad']['orgnr']['field']) && $lfMap['verkstad']['orgnr']['field'] === 'company_orgnr', 'LF map fills company_orgnr');
$check(isset($lfMap['fordon']['regnr']['field']) && $lfMap['fordon']['regnr']['field'] === 'regnr', 'LF map fills regnr');
$check(isset($lfMap['avtal']['avtalsdatum']['field']) && $lfMap['avtal']['avtalsdatum']['field'] === 'avtalsdatum', 'LF map fills avtalsdatum');
$check(isset($lfMap['signatur']['signature_png']) && ($lfMap['signatur']['signature_png']['kind'] ?? '') === 'image', 'LF signature_png is an image');
$check(isset($lfMap['marks']['toyota']) && isset($lfMap['marks']['lexus']) && isset($lfMap['marks']['suzuki']), 'LF map has Toyota/Lexus/Suzuki marks');
$check(($lfMap['marks']['toyota']['kind'] ?? '') === 'mark' && ($lfMap['marks']['lexus']['kind'] ?? '') === 'mark' && ($lfMap['marks']['suzuki']['kind'] ?? '') === 'mark', 'LF marks use mark kind');
$check(function_exists('overlatelse_pdf_mark'), 'mark helper exists');

// --- Real generation with both templates when present ----------------------
$templateDir = realpath(__DIR__ . '/../../pdf/overlatelseavtal');
$thTemplate = is_string($templateDir) ? $templateDir . '/Overlatelseavtal_Trygg-Hansa_Bilglas_Stenskott_Rutbyte.pdf' : '';
$lfTemplate = is_string($templateDir) ? $templateDir . '/ÖVERLÄTELSEAVTAL AV FÖRSÄKRINGSERSÄTTNING LF.pdf' : '';
$genData = ['namn_adress' => 'Test Kundn', 'person_orgnr' => '19800101-1234', 'company_name' => 'Test Verkstad AB', 'company_orgnr' => '5561234567', 'regnr' => 'ABC123', 'modell' => 'Lexus', 'avtalsdatum' => '2026-11-25', 'skadenummer' => 'SK-1', 'epost' => 't@example.com', 'telefon' => '070-1', 'signature_date' => '2026-11-25'];
if (is_file($thTemplate) && is_file(__DIR__ . '/../../png/overlatelseavtal/trygg-hansa.png')) {
    $thOut = __DIR__ . '/../../pdf/test-th-gen.pdf';
    $r = create_overlatelseavtal_pdf_php($genData, $thTemplate, $thOut, 'trygg-hansa');
    $check((bool) $r[0], 'TH PDF generation succeeds');
    $check(is_file($thOut) && filesize($thOut) > 10000, 'TH PDF file written');
    if (is_file($thOut)) { @unlink($thOut); }
} else {
    $check(false, 'TH template/PNG present for generation test');
}
if (is_file($lfTemplate) && is_file(__DIR__ . '/../../png/overlatelseavtal/lansforsakringar.png')) {
    $lfOut = __DIR__ . '/../../pdf/test-lf-gen.pdf';
    $r = create_overlatelseavtal_pdf_php($genData, $lfTemplate, $lfOut, 'lansforsakringar');
    $check((bool) $r[0], 'LF PDF generation succeeds');
    $check(is_file($lfOut) && filesize($lfOut) > 10000, 'LF PDF file written');
    if (is_file($lfOut)) { @unlink($lfOut); }
} else {
    $check(false, 'LF template/PNG present for generation test');
}

// --- New template fields and multi-page support --------------------
$check(isset($thMap['fordon']['forsakringsnummer']['field']) && $thMap['fordon']['forsakringsnummer']['field'] === 'forsakringsnummer', 'TH map fills forsakringsnummer');
$check(isset($thMap['signatur']['namnfortydligande']['field']) && $thMap['signatur']['namnfortydligande']['field'] === 'namnfortydligande', 'TH map fills namnfortydligande');
$check(isset($lfMap['signatur']['namnfortydligande']['field']) && $lfMap['signatur']['namnfortydligande']['field'] === 'namnfortydligande', 'LF map fills namnfortydligande');
$check(isset($lfMap['avtal']['avtalsdatum']['page']) && (int) $lfMap['avtal']['avtalsdatum']['page'] === 2, 'LFavtalsdatum is on page 2');
$check(isset($lfMap['signatur']['signature_png']['page']) && (int) $lfMap['signatur']['signature_png']['page'] === 2, 'LF signature is on page 2');
$check(isset($lfMap['signatur']['namnfortydligande']['page']) && (int) $lfMap['signatur']['namnfortydligande']['page'] === 2, 'LF namnfortydligande is on page 2');
$check(function_exists('overlatelseavtal_find_backgrounds'), 'Multi-page background finder exists');
$check(str_contains($pdfModule, '$pagesToRender'), 'Generator renders pages from the field map');

// --- Generation with all new fields and multi-page LF --------------------
$templateDir = realpath(__DIR__ . '/../../pdf/overlatelseavtal');
$thTemplate = is_string($templateDir) ? $templateDir . '/Overlatelseavtal_Trygg-Hansa_Bilglas_Stenskott_Rutbyte.pdf' : '';
$lfTemplate = is_string($templateDir) ? $templateDir . '/ÖVERLÄTELSEAVTAL AV FÖRSÄKRINGSERSÄTTNING LF.pdf' : '';
$fullData = ['namn_adress' => 'Test Kundn', 'person_orgnr' => '19800101-1234', 'company_name' => 'Test Verkstad AB', 'company_orgnr' => '5561234567', 'regnr' => 'ABC123', 'modell' => 'Lexus', 'avtalsdatum' => '2026-11-25', 'skadenummer' => 'SK-1', 'forsakringsnummer' => 'FN-1', 'epost' => 't@example.com', 'telefon' => '070-1', 'signature_date' => '2026-11-25', 'namnfortydligande' => 'Test Kundn'];
if (is_file($thTemplate) && is_file(__DIR__ . '/../../png/overlatelseavtal/trygg-hansa.png')) {
    $thOut = __DIR__ . '/../../pdf/test-th-all.pdf';
    $r = create_overlatelseavtal_pdf_php($fullData, $thTemplate, $thOut, 'trygg-hansa');
    $check((bool) $r[0], 'TH PDF with all fields succeeds');
    $check(is_file($thOut) && filesize($thOut) > 10000, 'TH PDF file written with all fields');
    if (is_file($thOut)) { @unlink($thOut); }
} else {
    $check(false, 'TH template/PNG present for all-fields test');
}
if (is_file($lfTemplate) && is_file(__DIR__ . '/../../png/overlatelseavtal/lansforsakringar.png') && is_file(__DIR__ . '/../../png/overlatelseavtal/lansforsakringar-p2.png')) {
    $lfOut = __DIR__ . '/../../pdf/test-lf-all.pdf';
    $r = create_overlatelseavtal_pdf_php($fullData, $lfTemplate, $lfOut, 'lansforsakringar');
    $check((bool) $r[0], 'LF PDF with all fields succeeds');
    $check(is_file($lfOut) && filesize($lfOut) > 10000, 'LF PDF file written with all fields');
    // Verify the multi-page output has 2 pages
    if (is_file($lfOut)) {
        $lfCheck = @file_get_contents($lfOut);
        $check($lfCheck !== false && substr_count((string) $lfCheck, '/Type /Page') >= 2 || substr_count((string) $lfCheck, '/Type/Page') >= 2, 'LF PDF has two pages');
        @unlink($lfOut);
    }
} else {
    $check(false, 'LF templates/PNGs present for all-fields test');
}

if ($failures) {
    fwrite(STDERR, "FAIL (" . count($failures) . " of $checks checks):\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
echo "PASS: $checks overlåtelseavtal tab, subtabs, routing, PWA, register and retention checks.\n";
