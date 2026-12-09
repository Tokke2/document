<?php
declare(strict_types=1);
// Render-test för TH (Trygg Hansa) överlåtelseavtal: rendera PDF och spara
// positionsdata så en separat Python-analys kan verifiera att values hamnar
// på rätt rader (samma rader som labels), inte omvända.
require __DIR__ . '/../../includes/overlatelseavtal_pdf.php';

$appRoot = realpath(__DIR__ . "/../..");
$templatePath = $appRoot . '/pdf/overlatelseavtal/Overlatelseavtal_Trygg-Hansa_Bilglas_Stenskott_Rutbyte.pdf';
$outputPath = $appRoot . '/pdf/_tmp_th_render_test.pdf';
@unlink($outputPath);

$data = [
    'namn_adress' => 'Test Förnamn Efternamn',
    'person_orgnr' => '19900101-1234',
    'forsakringsnummer' => 'TH-12345678',
    'skadenummer' => 'SK-998877',
    'regnr' => 'ABC123',
    'namnfortydligande' => 'Test Förnamn',
    'signature_png' => '',
    'signature_date' => '',
];

$result = create_overlatelseavtal_pdf_php($data, $templatePath, $outputPath, 'trygg-hansa');
$ok = $result[0];
$message = $result[1];
$code = $result[2];
if (!$ok) {
    fwrite(STDERR, "RENDER FAILED: $message ($code)\n");
    exit(1);
}

// Svara med output-sökväg till analysen.
echo $outputPath;
