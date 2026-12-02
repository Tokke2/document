<?php
declare(strict_types=1);

// A clean customer-facing route for a shared tablet or phone. Keep the page
// pinned to customer mode; only forward public shell assets, the original PDF
// templates, or a tightly-shaped generated PDF path. The shared file route
// still verifies that generated PDFs belong to this session's completed
// submission.
$overlatelseCustomerDone = isset($_GET['done']) && is_string($_GET['done']) && $_GET['done'] === '1';
$overlatelseCustomerMailStatus = isset($_GET['mail']) && is_string($_GET['mail']) && in_array($_GET['mail'], ['sent', 'failed'], true)
    ? $_GET['mail']
    : '';
$overlatelseCustomerTextFitWarning = isset($_GET['text_fit_warning']) && is_string($_GET['text_fit_warning']) && $_GET['text_fit_warning'] === '1';
$overlatelseCustomerTextFitFields = isset($_GET['text_fit_fields']) && is_string($_GET['text_fit_fields']) ? $_GET['text_fit_fields'] : '';
$overlatelseCustomerBolag = isset($_GET['bolag']) && is_string($_GET['bolag']) && in_array($_GET['bolag'], ['trygg-hansa', 'lansforsakringar'], true) ? $_GET['bolag'] : 'trygg-hansa';
$overlatelseCustomerFileRoutes = [];
$overlatelseCustomerPublicAssets = [
    'assets/tadega-icon.svg', // Shared windshield mark; no other SVG is made public.
    'assets/apple-touch-icon.png',
    'assets/pwa-icon-192.png',
    'assets/pwa-icon-512.png',
    'assets/portal.css',
    'assets/signature_pad.js',
];
$overlatelseCustomerPublicTemplates = [
    'pdf/overlatelseavtal/Overlatelseavtal_Trygg-Hansa_Bilglas_Stenskott_Rutbyte.pdf',
    'pdf/overlatelseavtal/Överlåtelseavtal Trygg Hansa.pdf',
    'pdf/overlatelseavtal/Överlåtelseavtal_Trygg-Hansa.pdf',
    'pdf/overlatelseavtal/ÖVERLÄTELSEAVTAL AV FÖRSÄKRINGSERSÄTTNING LF.pdf',
    'pdf/overlatelseavtal/Överlåtelseavtal Länsförsäkringar.pdf',
    'pdf/overlatelseavtal/Överlåtelseavtal_Länsförsäkringar.pdf',
    'pdf/overlatelseavtal/Överlåtelseavtal_Lansforsakringar.pdf',
];
foreach (['view_file', 'download_file'] as $overlatelseCustomerFileKey) {
    $overlatelseCustomerFile = isset($_GET[$overlatelseCustomerFileKey]) && is_string($_GET[$overlatelseCustomerFileKey])
        ? $_GET[$overlatelseCustomerFileKey]
        : '';
    $isGeneratedOverlatelsePdf = preg_match(
        '~\\Apdf/([A-Z0-9-]{2,12})/Överlåtelseavtal-(trygg-hansa|lansforsakringar)-\\1-\\d{8}-\\d{6}-[a-f0-9]{6}\\.pdf\\z~D',
        $overlatelseCustomerFile
    ) === 1;
    if (
        in_array($overlatelseCustomerFile, $overlatelseCustomerPublicAssets, true) ||
        in_array($overlatelseCustomerFile, $overlatelseCustomerPublicTemplates, true) ||
        $isGeneratedOverlatelsePdf
    ) {
        $overlatelseCustomerFileRoutes[$overlatelseCustomerFileKey] = $overlatelseCustomerFile;
    }
}
$_GET = [
    'tab' => 'overlatelseavtal',
    'mode' => 'customer',
    'bolag' => $overlatelseCustomerBolag,
];
if ($overlatelseCustomerDone) {
    $_GET['done'] = '1';
}
if ($overlatelseCustomerMailStatus !== '') {
    $_GET['mail'] = $overlatelseCustomerMailStatus;
}
if ($overlatelseCustomerTextFitWarning) {
    $_GET['text_fit_warning'] = '1';
}
if ($overlatelseCustomerTextFitFields !== '') {
    $_GET['text_fit_fields'] = $overlatelseCustomerTextFitFields;
}
foreach ($overlatelseCustomerFileRoutes as $overlatelseCustomerFileKey => $overlatelseCustomerFile) {
    $_GET[$overlatelseCustomerFileKey] = $overlatelseCustomerFile;
}

// Installable customer PWA uses a route-scoped manifest/worker and can never
// switch this entry point to another portal area through query parameters.
define('TADEGA_PWA_APP', 'overlatelseavtal');
require __DIR__ . '/index.php';
