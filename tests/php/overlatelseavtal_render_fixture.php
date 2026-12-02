<?php
declare(strict_types=1);

/**
 * Render fixture for the Överlåtelseavtal staff tab:
 * stubs the portal helpers and includes tabs/overlatelseavtal.php to verify
 * the staff render, subtabs, edit/signing states and the customer-PWA form.
 * Run: npx --yes @php-wasm/cli tests/php/overlatelseavtal_render_fixture.php
 */

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="test">'; }
function portal_overlatelse_new_action_token(string $kind, string $id = ''): string { return str_repeat('a', 32); }
function portal_skade_admin_can_omit_accident_date(): bool { return false; }
function portal_overlatelse_editable_record_by_id(string $id): ?array { return null; }
function portal_overlatelse_signature_data_uri_from_record(array $record): string { return ''; }

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $message) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures[] = $message;
    }
};

$render = static function (array $get = [], array $post = [], bool $languageSv = true): string {
    $_GET = $get;
    $_POST = $post;
    $portalLanguage = $languageSv ? 'sv' : 'en';
    $portalPostError = '';
    $portalOverlatelseTextFitConfirmationRequired = false;
    $portalCsrfFailed = false;
    $portalIsScopedPwa = false;
    $isSkadeCustomerMode = false;
    ob_start();
    include __DIR__ . '/../../tabs/overlatelseavtal.php';
    return (string) ob_get_clean();
};

// --- Staff render, Swedish --------------------------------------------------
$staff = $render();
$check(str_contains($staff, 'oa-subtabs'), 'Staff render shows the company subtabs.');
$check(str_contains($staff, '?tab=overlatelseavtal&amp;bolag=trygg-hansa'), 'The Trygg Hansa subtab is present.');
$check(str_contains($staff, '?tab=overlatelseavtal&amp;bolag=lansforsakringar'), 'The Länsförsäkringar subtab is present.');
$check(str_contains($staff, 'Trygg Hansa'), 'Staff render names Trygg Hansa.');
$check(str_contains($staff, 'Länsförsäkringar'), 'Staff render names Länsförsäkringar.');
$check(str_contains($staff, 'id="oa-form"'), 'Staff render has the oa-form.');
$check(str_contains($staff, 'action="?tab=overlatelseavtal"'), 'Staff form posts to the overlatelseavtal tab.');
$check(str_contains($staff, 'generate_overlatelseavtal'), 'Staff form posts the generate_overlatelseavtal action.');
$check(str_contains($staff, 'csrf_token'), 'Staff form includes the CSRF token.');
$check(str_contains($staff, 'name="o[bolag]"'), 'Staff form carries the company slug field.');
$check(str_contains($staff, 'name="o[regnr]"'), 'Staff form carries the registration number field.');
$check(str_contains($staff, 'name="o[namn_adress]"'), 'Staff form carries the customer name/address field.');
$check(str_contains($staff, 'name="o[person_orgnr]"'), 'Staff form carries the personal/company number field.');
$check(str_contains($staff, 'name="o[avtalsdatum]"'), 'Staff form carries the agreement date field.');
$check(str_contains($staff, 'id="oa-signature-pad"'), 'Staff render has the signature canvas.');
$check(str_contains($staff, 'TadegaSignaturePad.attach'), 'Staff render wires the signature pad to signature_pad.js.');
$check(str_contains($staff, 'id="oa-save-sign-later"'), 'Staff render offers save-and-sign-later.');
$check(str_contains($staff, 'oa-pdf-preview') || str_contains($staff, 'oa-preview-details'), 'Staff render has a PDF preview area.');
$check(str_contains($staff, 'Förhandsvisning saknas'), 'Staff render reports the missing template gracefully when no template file is in pdf/overlatelseavtal/.');

// --- English render ---------------------------------------------------------
$en = $render([], [], false);
$check(str_contains($en, 'Transfer agreement'), 'English render labels the tab.');
$check(str_contains($en, 'Trygg Hansa'), 'English render keeps company names.');
$check(str_contains($en, 'Länsförsäkringar'), 'English render keeps company names.');

// --- Customer-PWA render ----------------------------------------------------
$customer = $render(['tab' => 'overlatelseavtal', 'mode' => 'customer', 'bolag' => 'trygg-hansa']);
$check(str_contains($customer, 'oa-form') || str_contains($customer, 'id="oa-form"'), 'Customer render includes the form.');
$check(preg_match('/oa-subtab active[^>]*\'?tab=overlatelseavtal&amp;bolag=trygg-hansa/', $customer) === 1, 'Customer render keeps the Trygg Hansa subtab selected.');

if ($failures) {
    fwrite(STDERR, "FAIL (" . count($failures) . " of $checks render checks):\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
echo "PASS: $checks overlåtelseavtal render fixture checks.\n";
