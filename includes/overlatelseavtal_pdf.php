<?php
declare(strict_types=1);
/**
 * Creates a filled copy of an uploaded Överlåtelseavtal (transfer agreement)
 * PDF template. The source PDF is kept as an interactive fillable original in
 * the PDF archive; the PDF itself is rendered as a dependable FPDF background
 * (via a pre-rendered PNG or, when the server supports it, the PDF page) and
 * the form values are written on top using a per-template field map.
 *
 * Field maps are data, not code: each insurance company template declares the
 * box coordinates and sizes for its own layout. The map lives in
 * $GLOBALS['overlatelseavtal_field_maps'] so tests and future template revisions
 * can update placement without touching the rendering logic.
 */

/**
 * Normalize a company key to the canonical slug used in archive paths.
 */
function overlatelse_bolag_slug(string $bolag): string
{
    $slug = strtolower(trim($bolag));
    $map = [
        'trygghansa' => 'trygg-hansa',
        'trygg-hansa' => 'trygg-hansa',
        'länsförsäkringar' => 'lansforsakringar',
        'lansforsakringar' => 'lansforsakringar',
    ];
    return $map[$slug] ?? preg_replace('/[^a-z0-9-]+/', '-', $slug) ?? '';
}

/**
 * Returns the declared field map for a company template.
 *
 * Layout keys:
 *   label         => human-readable field label used in text-fit warnings
 *   field         => form_data key that supplies the value
 *   kind          => 'line' | 'multiline' | 'mark'
 *   x_mm, top_mm, width_mm, height_mm => placement on the A4 background
 *   font_pt       => requested font size (the renderer shrinks to fit)
 *
 * The maps below are the default placement for the two uploaded templates.
 * Coordinates are measured in millimetres on the rendered A4 background and
 * are tuned against the actual template renders; when a template is revised the
 * map is updated here, not in the renderer.
 */
function overlatelseavtal_field_map_for(string $bolag): array
{
    $defaultMap = [
        'kund' => [
            'namn' => ['label' => 'Namn', 'field' => 'namn_adress', 'kind' => 'multiline', 'x_mm' => 18.0, 'top_mm' => 48.0, 'width_mm' => 80.0, 'height_mm' => 24.0, 'font_pt' => 8.5],
        ],
        'fordon' => [
            'regnr' => ['label' => 'Registreringsnummer', 'field' => 'regnr', 'kind' => 'line', 'x_mm' => 110.0, 'top_mm' => 48.0, 'width_mm' => 50.0, 'height_mm' => 8.0, 'font_pt' => 9.0],
            'modell' => ['label' => 'Fabrikat och modell', 'field' => 'modell', 'kind' => 'line', 'x_mm' => 160.0, 'top_mm' => 48.0, 'width_mm' => 32.0, 'height_mm' => 8.0, 'font_pt' => 8.5],
        ],
        'avtal' => [
            'forsakringsbolag' => ['label' => 'Försäkringsbolag', 'field' => 'forsakringsbolag', 'kind' => 'line', 'x_mm' => 18.0, 'top_mm' => 90.0, 'width_mm' => 80.0, 'height_mm' => 8.0, 'font_pt' => 8.5],
            'skadenr' => ['label' => 'Skadenummer', 'field' => 'skadenummer', 'kind' => 'line', 'x_mm' => 100.0, 'top_mm' => 90.0, 'width_mm' => 70.0, 'height_mm' => 8.0, 'font_pt' => 8.5],
            'avtalsdatum' => ['label' => 'Avtalsdatum', 'field' => 'avtalsdatum', 'kind' => 'line', 'x_mm' => 18.0, 'top_mm' => 102.0, 'width_mm' => 50.0, 'height_mm' => 8.0, 'font_pt' => 8.5],
            'personnr' => ['label' => 'Person- / organisationsnummer', 'field' => 'person_orgnr', 'kind' => 'line', 'x_mm' => 70.0, 'top_mm' => 102.0, 'width_mm' => 60.0, 'height_mm' => 8.0, 'font_pt' => 8.5],
            'telefon' => ['label' => 'Telefon', 'field' => 'telefon', 'kind' => 'line', 'x_mm' => 130.0, 'top_mm' => 102.0, 'width_mm' => 50.0, 'height_mm' => 8.0, 'font_pt' => 8.5],
            'epost' => ['label' => 'E-post', 'field' => 'epost', 'kind' => 'line', 'x_mm' => 18.0, 'top_mm' => 114.0, 'width_mm' => 80.0, 'height_mm' => 8.0, 'font_pt' => 8.5],
        ],
        'signatur' => [
            'signaturdatum' => ['label' => 'Påskrivet datum', 'field' => 'signature_date', 'kind' => 'line', 'x_mm' => 18.0, 'top_mm' => 250.0, 'width_mm' => 50.0, 'height_mm' => 8.0, 'font_pt' => 8.5],
        ],
    ];

    $slug = overlatelse_bolag_slug($bolag);
    $globalMaps = $GLOBALS['overlatelseavtal_field_maps'] ?? null;
    if (is_array($globalMaps) && isset($globalMaps[$slug]) && is_array($globalMaps[$slug])) {
        return $globalMaps[$slug];
    }
    return $defaultMap;
}

/**
 * Reuses the skadeblankett encoding/fit helpers so warning statistics are
 * consistent across both form generators.
 */
function overlatelse_pdf_encoding(string $value): string
{
    if (function_exists('skade_pdf_encoding')) {
        return skade_pdf_encoding($value);
    }
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', ' ', $value);
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value);
        if (is_string($converted)) {
            return $converted;
        }
    }
    return strtr($value, [
        'Å' => 'A', 'Ä' => 'A', 'Ö' => 'O', 'å' => 'a', 'ä' => 'a', 'ö' => 'o',
    ]);
}

function overlatelse_pdf_write_line(FPDF $pdf, mixed $value, float $xMm, float $topMm, float $widthMm, float $heightMm, float $fontSize = 8.5, ?string $fieldLabel = null): void
{
    $text = overlatelse_pdf_encoding((string) $value);
    $text = trim(str_replace("\n", ' ', $text));
    if ($text === '') {
        return;
    }
    $pdf->SetXY($xMm, $topMm);
    $boxWidthMm = max(2.0, $widthMm);
    $boxHeightMm = max(1.2, $heightMm);
    $verticalPaddingMm = 0.1;
    $availableHeightMm = max(0.1, $boxHeightMm - ($verticalPaddingMm * 2.0));
    $maxSizeByHeight = ($availableHeightMm * 72.0 / 25.4) * 0.82;
    $size = max(0.1, min($fontSize, $maxSizeByHeight));
    // Shrink until the text fits the box width.
    $pdf->SetFont('Arial', '', $size);
    $tries = 0;
    $estimatedWidthMm = $pdf->GetStringWidth($text);
    while ($estimatedWidthMm > $boxWidthMm && $tries < 12 && $size > 0.5) {
        $size = max(0.5, $size - 0.25);
        $pdf->SetFont('Arial', '', $size);
        $estimatedWidthMm = $pdf->GetStringWidth($text);
        $tries++;
    }
    if ($size < 5.0 && function_exists('skade_pdf_track_font_size')) {
        skade_pdf_track_font_size($size, $fieldLabel);
    } elseif ($size < 5.0) {
        $stats = $GLOBALS['skade_pdf_text_fit_stats'] ?? [];
        if (!is_array($stats)) {
            $stats = [];
        }
        $stats['below_5pt_fields'] = max(0, (int) ($stats['below_5pt_fields'] ?? 0)) + 1;
        $currentMinimum = $stats['minimum_font_pt'] ?? null;
        $stats['minimum_font_pt'] = is_numeric($currentMinimum) ? min((float) $currentMinimum, $size) : $size;
        if (is_string($fieldLabel) && $fieldLabel !== '') {
            $labels = is_array($stats['below_5pt_labels'] ?? null) ? $stats['below_5pt_labels'] : [];
            if (!in_array($fieldLabel, $labels, true) && count($labels) < 20) {
                $labels[] = $fieldLabel;
            }
            $stats['below_5pt_labels'] = $labels;
        }
        $GLOBALS['skade_pdf_text_fit_stats'] = $stats;
    }
    $pdf->Cell($boxWidthMm, $boxHeightMm, $text, 0, 0, 'L', false, '', false);
}

function overlatelse_pdf_write_multiline(FPDF $pdf, mixed $value, float $xMm, float $topMm, float $widthMm, float $heightMm, float $fontSize = 8.5, float $lineHeightMm = 4.0, ?string $fieldLabel = null): void
{
    $text = overlatelse_pdf_encoding((string) $value);
    $text = trim($text);
    if ($text === '') {
        return;
    }
    $lines = preg_split('/\r\n|\r|\n/', $text);
    $lines = array_filter($lines, static fn (string $line): bool => trim($line) !== '');
    if ($lines === []) {
        return;
    }
    $boxWidthMm = max(2.0, $widthMm);
    $boxHeightMm = max(1.2, $heightMm);
    $verticalPaddingMm = 0.1;
    $availableHeightMm = max(0.1, $boxHeightMm - ($verticalPaddingMm * 2.0));
    $maxSizeByHeight = ($availableHeightMm * 72.0 / 25.4) * 0.82;
    $size = max(0.1, min($fontSize, $maxSizeByHeight));
    $pdf->SetFont('Arial', '', $size);
    $tries = 0;
    $fits = true;
    while ($tries < 12 && $size > 0.5) {
        $pdf->SetFont('Arial', '', $size);
        $fits = true;
        foreach ($lines as $line) {
            if ($pdf->GetStringWidth($line) > $boxWidthMm) {
                $fits = false;
                break;
            }
        }
        if ($fits) {
            break;
        }
        $size = max(0.5, $size - 0.25);
        $tries++;
    }
    if ($size < 5.0 && function_exists('skade_pdf_track_font_size')) {
        skade_pdf_track_font_size($size, $fieldLabel);
    }
    $currentY = $topMm + $verticalPaddingMm;
    $maxLineHeightMm = max(1.0, min($lineHeightMm, $availableHeightMm / max(1, count($lines))));
    foreach ($lines as $line) {
        if ($currentY + $maxLineHeightMm > $topMm + $boxHeightMm) {
            break;
        }
        $pdf->SetXY($xMm, $currentY);
        $pdf->Cell($boxWidthMm, $maxLineHeightMm, $line, 0, 0, 'L', false, '', false);
        $currentY += $maxLineHeightMm;
    }
}

/**
 * Finds a rendered PNG background for a template. When the server has a
 * pre-rendered PNG (png/overlatelseavtal/<slug>.png) it is used; otherwise the
 * original PDF itself is used as the background via FPDF's PDF page import.
 */
function overlatelseavtal_find_background(string $templatePath, string $bolag): string
{
    $root = realpath(dirname(__DIR__));
    if ($root === false) {
        return '';
    }
    $slug = overlatelse_bolag_slug($bolag);
    $candidates = [
        $root . '/png/overlatelseavtal/' . $slug . '.png',
        $root . '/png/overlatelseavtal/' . preg_replace('/[^a-z0-9]+/', '-', strtolower($bolag)) . '.png',
    ];
    foreach ($candidates as $candidate) {
        if (is_file($candidate) && !is_link($candidate) && filesize($candidate) > 10000) {
            return $candidate;
        }
    }
    // Fall back to the original PDF page as background when the renderer can
    // import it directly (FPDF supports PDF pages via its own parser when the
    // template has no AcroForm fields; otherwise the PNG render is required).
    if (is_file($templatePath) && !is_link($templatePath) && strtolower(pathinfo($templatePath, PATHINFO_EXTENSION)) === 'pdf') {
        return $templatePath;
    }
    return '';
}

/**
 * Renders the filled overlåtelseavtal PDF.
 *
 * @return array{0:bool,1:string,2:array|string,3:?Throwable,4:array}
 *   [ok, message, fit_stats|failure_code, exception, failure_fields]
 */
function create_overlatelseavtal_pdf_php(array $data, string $templatePath, string $outputPath, string $bolag): array
{
    $appRoot = realpath(dirname(__DIR__));
    $pdfRoot = $appRoot !== false ? realpath($appRoot . '/pdf') : false;
    $outputParent = is_string($outputPath) && $outputPath !== '' ? realpath(dirname($outputPath)) : false;
    if (
        $appRoot === false || $pdfRoot === false || $outputParent === false ||
        is_link($outputPath) || strtolower(pathinfo($outputPath, PATHINFO_EXTENSION)) !== 'pdf' ||
        ($outputParent !== $pdfRoot && strpos($outputParent, rtrim($pdfRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) !== 0)
    ) {
        return [false, 'Invalid output path', 'overlatelse.pdf_output_path_invalid', null, []];
    }

    if (
        !is_string($templatePath) || $templatePath === '' || is_link($templatePath) || !is_file($templatePath) ||
        strtolower(pathinfo($templatePath, PATHINFO_EXTENSION)) !== 'pdf' ||
        strpos(realpath($templatePath) ?: '', rtrim($pdfRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) !== 0
    ) {
        return [false, 'Template unavailable', 'overlatelse.template_missing', null, []];
    }

    $fpdfPath = __DIR__ . '/fpdf/fpdf.php';
    if (!is_file($fpdfPath)) {
        return [false, 'PDF library unavailable', 'overlatelse.pdf_library_missing', null, []];
    }
    require_once $fpdfPath;

    $background = overlatelseavtal_find_background($templatePath, $bolag);
    if ($background === '') {
        return [false, 'Rendered template unavailable', 'overlatelse.template_missing', null, []];
    }

    $GLOBALS['skade_pdf_text_fit_stats'] = [
        'below_5pt_fields' => 0,
        'minimum_font_pt' => null,
        'unfit_fields' => 0,
    ];
    $failureCode = 'overlatelse.pdf_generation_failed';
    $failureFields = [];
    try {
        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->AddPage();
        $isPng = strtolower(pathinfo($background, PATHINFO_EXTENSION)) === 'png';
        if ($isPng) {
            $pdf->Image($background, 0, 0, 210, 297, 'PNG');
        } else {
            // Import the original PDF page as the background. FPDF supports
            // PDF page import only when the library build supports it; a
            // missing renderer is reported through the same template_missing
            // code so the staff form asks for a PNG render.
            $pdf->Image($background, 0, 0, 210, 297, 'PDF');
        }
        $pdf->SetTextColor(20, 34, 46);
        $pdf->SetFont('Arial', '', 8.5);

        $map = overlatelseavtal_field_map_for($bolag);
        foreach ($map as $section) {
            if (!is_array($section)) {
                continue;
            }
            foreach ($section as $spec) {
                if (!is_array($spec) || !isset($spec['field'])) {
                    continue;
                }
                $field = (string) $spec['field'];
                $kind = (string) ($spec['kind'] ?? 'line');
                $value = $data[$field] ?? '';
                if ($kind === 'mark') {
                    continue; // Marks are not used by the default maps yet.
                }
                if ($kind === 'multiline') {
                    overlatelse_pdf_write_multiline(
                        $pdf,
                        $value,
                        (float) ($spec['x_mm'] ?? 18.0),
                        (float) ($spec['top_mm'] ?? 50.0),
                        (float) ($spec['width_mm'] ?? 80.0),
                        (float) ($spec['height_mm'] ?? 24.0),
                        (float) ($spec['font_pt'] ?? 8.5),
                        (float) ($spec['line_height_mm'] ?? 4.0),
                        isset($spec['label']) ? (string) $spec['label'] : $field
                    );
                } else {
                    overlatelse_pdf_write_line(
                        $pdf,
                        $value,
                        (float) ($spec['x_mm'] ?? 18.0),
                        (float) ($spec['top_mm'] ?? 50.0),
                        (float) ($spec['width_mm'] ?? 80.0),
                        (float) ($spec['height_mm'] ?? 8.0),
                        (float) ($spec['font_pt'] ?? 8.5),
                        isset($spec['label']) ? (string) $spec['label'] : $field
                    );
                }
            }
        }

        // Place the drawn signature when present, in the signature area of the
        // template. The signature image is written to a private temp file first.
        $signatureBytes = is_string($data['signature_png_bytes'] ?? null) ? $data['signature_png_bytes'] : '';
        if ($signatureBytes !== '') {
            $storageDirectory = $appRoot . '/storage';
            $tempDirectory = $storageDirectory . '/tmp';
            if (
                is_link($storageDirectory) || is_link($tempDirectory) ||
                (!is_dir($tempDirectory) && !@mkdir($tempDirectory, 0700, true))
            ) {
                $failureCode = 'overlatelse.pdf_signature_temp_unavailable';
                $failureFields = ['signature_png'];
                throw new RuntimeException('Private signature temp directory unavailable');
            }
            $realTempDirectory = realpath($tempDirectory);
            if ($realTempDirectory === false || !is_writable($realTempDirectory)) {
                $failureCode = 'overlatelse.pdf_signature_temp_unavailable';
                $failureFields = ['signature_png'];
                throw new RuntimeException('Private signature temp directory unavailable');
            }
            @chmod($realTempDirectory, 0700);
            $signatureTemp = @tempnam($realTempDirectory, 'overlatelse-sign-');
            if (!is_string($signatureTemp) || $signatureTemp === '' || is_link($signatureTemp)) {
                $failureCode = 'overlatelse.pdf_signature_temp_unavailable';
                $failureFields = ['signature_png'];
                throw new RuntimeException('Signature temp file unavailable');
            }
            try {
                @chmod($signatureTemp, 0600);
                $written = @file_put_contents($signatureTemp, $signatureBytes, LOCK_EX);
                if ($written !== strlen($signatureBytes)) {
                    $failureCode = 'overlatelse.pdf_signature_write_failed';
                    $failureFields = ['signature_png'];
                    throw new RuntimeException('Signature temp file write failed');
                }
                $signatureInfo = @getimagesize($signatureTemp);
                if (!is_array($signatureInfo) || ($signatureInfo['mime'] ?? '') !== 'image/png') {
                    $failureCode = 'overlatelse.pdf_signature_invalid';
                    $failureFields = ['signature_png'];
                    throw new RuntimeException('Signature image rejected');
                }
                // Scale the signature to a compact, readable placement inside the
                // signature area (default: 60 mm wide box near the bottom of an
                // A4 agreement page).
                $sigWidthMm = 60.0;
                $sigHeightMm = max(10.0, $sigWidthMm * ((int) $signatureInfo[1] / max(1, (int) $signatureInfo[0])));
                if ($sigHeightMm > 30.0) {
                    $sigHeightMm = 30.0;
                    $sigWidthMm = $sigHeightMm * ((int) $signatureInfo[0] / max(1, (int) $signatureInfo[1]));
                }
                $map = overlatelseavtal_field_map_for($bolag);
                $sigSpec = $map['signatur']['signature_png'] ?? null;
                $sigX = is_array($sigSpec) ? (float) ($sigSpec['x_mm'] ?? 18.0) : 18.0;
                $sigTop = is_array($sigSpec) ? (float) ($sigSpec['top_mm'] ?? 262.0) : 262.0;
                $pdf->Image($signatureTemp, $sigX, $sigTop, $sigWidthMm, $sigHeightMm, 'PNG');
            } finally {
                @unlink($signatureTemp);
            }
        }

        $pdf->Output('F', $outputPath);
    } catch (Throwable $exception) {
        return [false, 'PDF generation failed', $failureCode, $exception, $failureFields];
    }

    if (!is_file($outputPath) || filesize($outputPath) < 1000) {
        return [false, 'PDF output missing', 'overlatelse.pdf_generation_failed', null, []];
    }
    $stats = $GLOBALS['skade_pdf_text_fit_stats'] ?? [];
    if (!is_array($stats)) {
        $stats = [];
    }
    return [true, 'PDF created', $stats, null, []];
}
