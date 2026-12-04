<?php
declare(strict_types=1);

/**
 * Regression checks for the invoice work-photo upload feature.
 * Verifies the form HTML, JS wiring, server-side validation wiring,
 * archive display column and the reuse of skade_photo_data_uri_bytes.
 *
 * Run with a PHP CLI that can read the repository files:
 *   npx --yes @php-wasm/cli tests/php/invoice_photo_upload_regression.php
 */

$checks = 0;
$failures = [];
$check = static function (bool $condition, string $description) use (&$checks, &$failures): void {
    $checks++;
    if (!$condition) {
        $failures[] = $description;
    }
};

$root = dirname(__DIR__, 2);

// --- Form HTML in tabs/invoice.php ---
$invoiceSource = file_get_contents($root . '/tabs/invoice.php');

$check(str_contains($invoiceSource, 'data-photo-target="invoice-photo-value"'), 'Invoice form must have a file input with data-photo-target for photo upload.');
$check(str_contains($invoiceSource, 'data-photo-key="photo_work"'), 'Invoice photo input must use data-photo-key="photo_work".');
$check(str_contains($invoiceSource, 'capture="environment"'), 'Invoice photo input must have capture="environment" for mobile camera.');
$check(str_contains($invoiceSource, 'accept="image/jpeg,image/png"'), 'Invoice photo input must accept JPEG and PNG only.');
$check(str_contains($invoiceSource, 'name="i[photo_work]"'), 'Invoice form must have a hidden input named i[photo_work].');
$check(str_contains($invoiceSource, 'invoice-photo-value'), 'Invoice form must reference invoice-photo-value in both file input and hidden input.');
$check(str_contains($invoiceSource, 'invoice-photo-preview'), 'Invoice form must have a preview container with id invoice-photo-preview.');
$check(str_contains($invoiceSource, 'data-photo-remove="invoice-photo"'), 'Invoice photo preview must have a remove button with data-photo-remove.');
$check(str_contains($invoiceSource, 'invoice-photo-field'), 'Invoice form must use invoice-photo-field CSS class.');
$check(str_contains($invoiceSource, '$editInvoice[\'photo_work\']'), 'Invoice form must populate photo_work from $editInvoice.');

// --- JS photo logic in tabs/invoice.php ---
$check(str_contains($invoiceSource, 'invPhotoHiddenFor'), 'Invoice JS must define invPhotoHiddenFor helper.');
$check(str_contains($invoiceSource, 'invPhotoPreviewFor'), 'Invoice JS must define invPhotoPreviewFor helper.');
$check(str_contains($invoiceSource, 'invSyncPhotoPreview'), 'Invoice JS must define invSyncPhotoPreview function.');
$check(str_contains($invoiceSource, 'invFailPhotoCapture'), 'Invoice JS must define invFailPhotoCapture function.');
$check(str_contains($invoiceSource, 'invFinishPhotoCapture'), 'Invoice JS must define invFinishPhotoCapture function.');
$check(str_contains($invoiceSource, 'invCapturePhoto'), 'Invoice JS must define invCapturePhoto function.');
$check(str_contains($invoiceSource, "form.querySelectorAll('input[type=\"file\"][data-photo-target]')"), 'Invoice JS must bind photo inputs via querySelectorAll on form.');
$check(str_contains($invoiceSource, '540000'), 'Invoice JS must enforce 540000 byte data URI cap.');
$check(str_contains($invoiceSource, '1600'), 'Invoice JS must enforce 1600px max edge for canvas resize.');
$check(str_contains($invoiceSource, '200'), 'Invoice JS must enforce 200px minimum dimension check.');
$check(str_contains($invoiceSource, '20 * 1024 * 1024'), 'Invoice JS must enforce 20 MB file size limit.');

// --- Print CSS for photo in tabs/invoice.php ---
$check(str_contains($invoiceSource, '.invoice-photo-preview img'), 'Invoice print CSS must include photo preview img styling.');

// --- Server-side validation in index.php ---
$indexSource = file_get_contents($root . '/index.php');

$check(str_contains($indexSource, "portal_post_text(\$i, 'photo_work'"), 'portal_save_invoice must read photo_work from $_POST[\'i\'].');
$check(str_contains($indexSource, 'skade_photo_data_uri_bytes($photoWorkRaw'), 'portal_save_invoice must validate photo_work via skade_photo_data_uri_bytes.');
$check(str_contains($indexSource, 'photoWorkBytes'), 'portal_save_invoice must use photoWorkBytes variable.');
$check(str_contains($indexSource, "'photo_work' => \$photoWorkBytes"), 'Invoice record must store photo_work from photoWorkBytes.');

// --- Archive display in tabs/archive.php ---
$archiveSource = file_get_contents($root . '/tabs/archive.php');

$check(str_contains($archiveSource, 'photo_work'), 'Archive must reference photo_work for invoice records.');
$check(str_contains($archiveSource, 'invoice-photo-preview') || str_contains($archiveSource, 'max-width:60px'), 'Archive must display invoice photo thumbnail.');

// --- Validator reuse ---
require_once $root . '/includes/fpdf/fpdf.php';
require_once $root . '/includes/skadeblankett_pdf.php';
require_once $root . '/functions.php';

// Small 200x200 JPEG data URI literal (same as skade test)
$j200Literal = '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';

$validPhoto = skade_photo_data_uri_bytes('data:image/jpeg;base64,' . $j200Literal);
$check(is_array($validPhoto) && $validPhoto['mime'] === 'image/jpeg', 'skade_photo_data_uri_bytes must accept a valid JPEG for invoice photo validation.');

$failureCode = '';
$invalidPhoto = skade_photo_data_uri_bytes('data:image/jpeg;base64,' . str_repeat('A', 550000), $failureCode);
$check($invalidPhoto === null && $failureCode !== '', 'skade_photo_data_uri_bytes must reject oversized data URIs for invoice photos.');

// --- Verify photo_work is in the invoice record structure ---
// Check that the invoice record includes photo_work by searching for it in the save section
$saveSection = substr($indexSource, strpos($indexSource, '$invoice = ['));
$check(str_contains($saveSection, "'photo_work'"), 'Invoice record must include photo_work field in the saved structure.');

if ($failures) {
    fwrite(STDERR, 'FAIL: ' . count($failures) . ' check(s) failed:\n');
    foreach ($failures as $failure) {
        fwrite(STDERR, '  - ' . $failure . "\n");
    }
    exit(1);
}

echo 'PASS: ' . $checks . " invoice photo upload regression checks.\n";
exit(0);
