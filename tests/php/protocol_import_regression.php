<?php
/**
 * Regression: service-protocol document import (docx/pdf → form fields + items).
 * Verifierar:
 *  - extension detection and MIME sniffing
 *  - docx parsing (paragraphs + table → fields + items)
 *  - pdf parsing (content streams → fields + items)
 *  - field normalisation (reg, date, km, customer, tech, description)
 *  - item extraction from tables and from PDF header sequences
 *  - article registration (label/numeric filtering, de-duplication)
 */
declare(strict_types=1);

error_reporting(E_ALL);

require __DIR__ . '/../../functions.php';
require __DIR__ . '/../../includes/protocol_catalog.php';
require __DIR__ . '/../../includes/protocol_import.php';
require __DIR__ . '/../../includes/fpdf/fpdf.php';

$failures = 0;
$checks = 0;
function check(bool $condition, string $label): void {
    global $failures, $checks;
    $checks++;
    if (!$condition) {
        $failures++;
        echo "FAIL: $label\n";
    } else {
        echo "ok: $label\n";
    }
}

$temp = sys_get_temp_dir() . '/tadega-protocol-import-test';
@mkdir($temp, 0700, true);

/* --- 1. Extension + MIME sniffing --- */
check(portal_protocol_import_extension('report.docx') === 'docx', 'detects .docx');
check(portal_protocol_import_extension('report.pdf') === 'pdf', 'detects .pdf');
check(portal_protocol_import_extension('report.doc') === '', 'rejects .doc');
check(portal_protocol_import_extension('report.txt') === '', 'rejects .txt');
check(portal_protocol_import_extension('noext') === '', 'rejects no extension');
check(portal_protocol_import_looks_like('PK\x03\x04rest', 'docx') === true, 'sniffs docx zip signature');
check(portal_protocol_import_looks_like('%PDF-1.4', 'pdf') === true, 'sniffs pdf signature');
check(portal_protocol_import_looks_like('plain text', 'pdf') === false, 'rejects non-pdf bytes');

/* --- 2. Build a minimal docx with paragraphs and a table --- */
$docxPath = $temp . '/test.docx';
$ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
$paras = ['Serviceprotokoll', 'Reg: ABC 123 XY', 'Datum: 2025-03-14', 'Km: 45 820', 'Kund: Åbergs Mekanik', 'Tekniker: Lars Persson', 'Beskrivning: Utbyte av vindruta'];
$body = '';
foreach ($paras as $p) {
    $body .= '<w:p><w:r><w:t xml:space="preserve">' . htmlspecialchars($p, ENT_QUOTES | ENT_XML1, 'UTF-8') . '</w:t></w:r></w:p>';
}
$table = '<w:tbl>';
foreach ([['Artikel', 'Antal', 'Specifikation'], ['Vindusviskare', '2', 'Fram'], ['Glasrengöring', '1', 'Standard']] as $row) {
    $table .= '<w:tr>';
    foreach ($row as $cell) {
        $table .= '<w:tc><w:p><w:r><w:t xml:space="preserve">' . htmlspecialchars($cell, ENT_QUOTES | ENT_XML1, 'UTF-8') . '</w:t></w:r></w:p></w:tc>';
    }
    $table .= '</w:tr>';
}
$table .= '</w:tbl>';
$body .= $table;
$documentXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document ' . $ns . '><w:body>' . $body . '</w:body></w:document>';
$contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>';
$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>';
$zip = new ZipArchive();
$zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('[Content_Types].xml', $contentTypes);
$zip->addFromString('_rels/.rels', $rels);
$zip->addFromString('word/document.xml', $documentXml);
$zip->close();

/* --- 3. DOCX parse + field mapping --- */
$docx = portal_protocol_import_extract($docxPath, 'test.docx');
check($docx !== false, 'docx extract succeeds');
check($docx !== false && $docx['format'] === 'docx', 'docx format recorded');
check($docx !== false && $docx['quality'] === 'full', 'docx quality full');
check($docx !== false && count($docx['lines']) >= 7, 'docx paragraphs parsed');
check($docx !== false && count($docx['tables']) === 1, 'docx table parsed');

$docxFields = portal_protocol_import_fields($docx);
check($docxFields['reg'] === 'ABC 123 XY', 'docx reg extracted');
check($docxFields['date'] === '2025-03-14', 'docx date extracted');
check($docxFields['km'] === '45820', 'docx km digits extracted (spaces stripped)');
check($docxFields['customer'] === 'Åbergs Mekanik', 'docx customer extracted');
check($docxFields['tech'] === 'Lars Persson', 'docx tech extracted');
check($docxFields['description'] === 'Utbyte av vindruta', 'docx description extracted');
check(count($docxFields['items']) === 2, 'docx table items extracted');
check($docxFields['items'][0]['art'] === 'Vindusviskare' && $docxFields['items'][0]['qty'] === '2' && $docxFields['items'][0]['spec'] === 'Fram', 'docx first item art/qty/spec');
check($docxFields['items'][1]['art'] === 'Glasrengöring' && $docxFields['items'][1]['spec'] === 'Standard', 'docx second item art/spec');

/* --- 4. Build a text-based PDF with FPDF --- */
$pdfPath = $temp . '/test.pdf';
$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Helvetica', 'B', 14);
$pdf->Cell(0, 10, 'Serviceprotokoll', 0, 1);
$pdf->SetFont('Helvetica', '', 11);
$pdf->Cell(0, 8, 'Reg: XYZ 999 ZZ', 0, 1);
$pdf->Cell(0, 8, 'Datum: 2025-04-02', 0, 1);
$pdf->Cell(0, 8, 'Km: 12345', 0, 1);
$pdf->Cell(0, 8, 'Kund: Nilssons Verkstad', 0, 1);
$pdf->Cell(0, 8, 'Tekniker: Eva Svensson', 0, 1);
$pdf->Cell(0, 8, 'Beskrivning: Service av bromsar', 0, 1);
$pdf->Ln(4);
$pdf->SetFont('Helvetica', 'B', 11);
$pdf->Cell(40, 8, 'Artikel', 1, 0, 'L');
$pdf->Cell(20, 8, 'Antal', 1, 0, 'L');
$pdf->Cell(60, 8, 'Spec', 1, 1, 'L');
$pdf->SetFont('Helvetica', '', 10);
$pdf->Cell(40, 8, 'Bromsklossar', 1, 0, 'L');
$pdf->Cell(20, 8, '4', 1, 0, 'L');
$pdf->Cell(60, 8, 'Fram', 1, 1, 'L');
$pdf->Cell(40, 8, 'Bromsrör', 1, 0, 'L');
$pdf->Cell(20, 8, '2', 1, 0, 'L');
$pdf->Cell(60, 8, 'Standard', 1, 1, 'L');
$pdf->Output($pdfPath, 'F');

/* --- 5. PDF parse + field mapping --- */
$pdfp = portal_protocol_import_extract($pdfPath, 'test.pdf');
check($pdfp !== false, 'pdf extract succeeds');
check($pdfp !== false && $pdfp['format'] === 'pdf', 'pdf format recorded');
check($pdfp !== false && $pdfp['quality'] === 'full', 'pdf quality full');
check($pdfp !== false && $pdfp['lines'] !== [], 'pdf text lines extracted');

$pdfFields = portal_protocol_import_fields($pdfp);
check($pdfFields['reg'] === 'XYZ 999 ZZ', 'pdf reg extracted');
check($pdfFields['date'] === '2025-04-02', 'pdf date extracted');
check($pdfFields['km'] === '12345', 'pdf km extracted');
check($pdfFields['customer'] === 'Nilssons Verkstad', 'pdf customer extracted');
check($pdfFields['tech'] === 'Eva Svensson', 'pdf tech extracted');
check($pdfFields['description'] === 'Service av bromsar', 'pdf description extracted');
check(count($pdfFields['items']) === 2, 'pdf items extracted from header sequence');
check($pdfFields['items'][0]['art'] === 'Bromsklossar' && $pdfFields['items'][0]['qty'] === '4' && $pdfFields['items'][0]['spec'] === 'Fram', 'pdf first item art/qty/spec');
check($pdfFields['items'][1]['art'] === 'Bromsrör' && $pdfFields['items'][1]['qty'] === '2' && $pdfFields['items'][1]['spec'] === 'Standard', 'pdf second item art/qty/spec');

/* --- 6. Date normalisation variants --- */
check(portal_protocol_import_parse_date('14.03.2025') === '2025-03-14', 'date dd.mm.yyyy');
check(portal_protocol_import_parse_date('2025-03-14') === '2025-03-14', 'date already ISO');
check(portal_protocol_import_parse_date('14 mars 2025') === '2025-03-14', 'date Swedish month');
check(portal_protocol_import_parse_date('nonsense') === '', 'unparseable date returns empty');

/* --- 7. Article registration: filtering + de-duplication --- */
$catalogBackup = dirname(__DIR__, 2) . '/storage/protocol_articles.json';
$catalogRestore = $catalogBackup . '.test-backup';
if (is_file($catalogBackup)) rename($catalogBackup, $catalogRestore);
@unlink(dirname(__DIR__, 2) . '/storage/protocol_articles.json.lock');

$regItems = [
    ['art' => 'Vindusviskare', 'qty' => '2', 'spec' => 'Fram'],
    ['art' => 'Kund', 'qty' => '', 'spec' => ''],
    ['art' => '123', 'qty' => '', 'spec' => ''],
    ['art' => 'Glasrengöring', 'qty' => '1', 'spec' => ''],
    ['art' => 'Vindusviskare', 'qty' => '2', 'spec' => 'Fram'],
];
$reg = portal_protocol_import_save_articles($regItems);
check($reg['saved'] === 2, 'two new articles saved');
check($reg['existing'] === 1, 'duplicate detected as existing');
check(count($reg['articles']) === 3, 'article result lists saved + existing');
$catalogList = portal_protocol_catalog_list();
check(count($catalogList) === 2, 'catalog holds two unique articles after registration');

// Clean up catalog state.
@unlink(dirname(__DIR__, 2) . '/storage/protocol_articles.json');
@unlink(dirname(__DIR__, 2) . '/storage/protocol_articles.json.lock');
if (is_file($catalogRestore)) rename($catalogRestore, $catalogBackup);

// Clean up temp files.
foreach (glob($temp . '/*') ?: [] as $f) @unlink($f);
@rmdir($temp);

echo "---\n";
if ($failures === 0) {
    echo "PASS: protocol import regression ($checks checks)\n";
    exit(0);
}
echo "FAIL: protocol import regression ($failures of $checks checks failed)\n";
exit(1);
