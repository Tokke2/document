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
    /*
     * Coordinates are measured against each template's real layout:
     * - Trygg Hansa (ReportLab, Helvetica 10pt): label baselines extracted
     *   from the content stream; values start after the label text.
     * - Länsförsäkringar (Word/AcroForm): text-field rects from the PDF
     *   form dictionary; values sit on the field baseline.
     * y is measured from the top of the A4 page (297 mm) and the 'page' key
     * selects which template page a value is written on (the LF template has
     * the signature area on page 2).
     */
    $maps = [
        'trygg-hansa' => [
            'kund' => [
                'namn' => ['label' => 'Namn', 'field' => 'namn_adress', 'kind' => 'line', 'x_mm' => 26.2, 'top_mm' => 44.2, 'width_mm' => 110.0, 'height_mm' => 8.0, 'font_pt' => 8.5, 'page' => 1],
                'personnr' => ['label' => 'Personnummer', 'field' => 'person_orgnr', 'kind' => 'line', 'x_mm' => 40.9, 'top_mm' => 48.4, 'width_mm' => 80.0, 'height_mm' => 8.0, 'font_pt' => 8.5, 'page' => 1],
            ],
            'verkstad' => [
                'foretagsnamn' => ['label' => 'F\xf6retagsnamn', 'field' => 'company_name', 'kind' => 'line', 'x_mm' => 38.3, 'top_mm' => 61.1, 'width_mm' => 80.0, 'height_mm' => 8.0, 'font_pt' => 8.5, 'page' => 1],
                'orgnr' => ['label' => 'Organisationsnummer', 'field' => 'company_orgnr', 'kind' => 'line', 'x_mm' => 51.5, 'top_mm' => 65.3, 'width_mm' => 70.0, 'height_mm' => 8.0, 'font_pt' => 8.5, 'page' => 1],
            ],
            'fordon' => [
                'forsakringsnummer' => ['label' => 'F\xf6rs\xe4kringsnummer', 'field' => 'forsakringsnummer', 'kind' => 'line', 'x_mm' => 45.2, 'top_mm' => 82.2, 'width_mm' => 60.0, 'height_mm' => 8.0, 'font_pt' => 8.5, 'page' => 1],
                'skadenummer' => ['label' => 'Skadenummer', 'field' => 'skadenummer', 'kind' => 'line', 'x_mm' => 39.7, 'top_mm' => 86.4, 'width_mm' => 60.0, 'height_mm' => 8.0, 'font_pt' => 8.5, 'page' => 1],
                'regnr' => ['label' => 'Registreringsnummer', 'field' => 'regnr', 'kind' => 'line', 'x_mm' => 50.5, 'top_mm' => 90.7, 'width_mm' => 60.0, 'height_mm' => 8.0, 'font_pt' => 8.5, 'page' => 1],
            ],
            'signatur' => [
                'signature_png' => ['label' => 'Signatur', 'field' => 'signature_png', 'kind' => 'image', 'x_mm' => 63.4, 'top_mm' => 230.0, 'width_mm' => 50.0, 'height_mm' => 12.0, 'page' => 1],
                'signature_date' => ['label' => 'P\xc3\xa5skrivet datum', 'field' => 'signature_date', 'kind' => 'line', 'x_mm' => 26.2, 'top_mm' => 247.5, 'width_mm' => 40.0, 'height_mm' => 8.0, 'font_pt' => 8.5, 'page' => 1],
                'namnfortydligande' => ['label' => 'Namnf\xf6rtydligande', 'field' => 'namnfortydligande', 'kind' => 'line', 'x_mm' => 45.2, 'top_mm' => 247.5, 'width_mm' => 80.0, 'height_mm' => 8.0, 'font_pt' => 8.5, 'page' => 1],
            ],
        ],
        'lansforsakringar' => [
            'kund' => [
                'namn' => ['label' => 'Namn', 'field' => 'namn_adress', 'kind' => 'line', 'x_mm' => 33.7, 'top_mm' => 52.1, 'width_mm' => 53.4, 'height_mm' => 6.2, 'font_pt' => 8.0, 'page' => 1],
                'personnr' => ['label' => 'Personnummer', 'field' => 'person_orgnr', 'kind' => 'line', 'x_mm' => 44.8, 'top_mm' => 59.0, 'width_mm' => 53.4, 'height_mm' => 6.2, 'font_pt' => 8.0, 'page' => 1],
            ],
            'verkstad' => [
                'foretagsnamn' => ['label' => 'F\xf6retagsnamn', 'field' => 'company_name', 'kind' => 'line', 'x_mm' => 43.7, 'top_mm' => 72.5, 'width_mm' => 52.4, 'height_mm' => 6.2, 'font_pt' => 8.0, 'page' => 1],
                'orgnr' => ['label' => 'Organisationsnummer', 'field' => 'company_orgnr', 'kind' => 'line', 'x_mm' => 53.4, 'top_mm' => 79.6, 'width_mm' => 53.4, 'height_mm' => 6.2, 'font_pt' => 8.0, 'page' => 1],
            ],
            'fordon' => [
                'regnr' => ['label' => 'Registreringsnummer', 'field' => 'regnr', 'kind' => 'line', 'x_mm' => 52.5, 'top_mm' => 106.8, 'width_mm' => 52.9, 'height_mm' => 6.2, 'font_pt' => 8.0, 'page' => 1],
            ],
            'marks' => [
                'toyota' => ['label' => 'Toyota', 'field' => 'modell', 'kind' => 'mark', 'x_mm' => 36.5, 'top_mm' => 114.6, 'width_mm' => 5.0, 'height_mm' => 5.0, 'page' => 1],
                'lexus' => ['label' => 'Lexus', 'field' => 'modell', 'kind' => 'mark', 'x_mm' => 47.6, 'top_mm' => 114.4, 'width_mm' => 5.0, 'height_mm' => 5.0, 'page' => 1],
                'suzuki' => ['label' => 'Suzuki', 'field' => 'modell', 'kind' => 'mark', 'x_mm' => 57.8, 'top_mm' => 114.6, 'width_mm' => 5.0, 'height_mm' => 5.0, 'page' => 1],
            ],
            'avtal' => [
                'avtalsdatum' => ['label' => 'Ort och datum', 'field' => 'avtalsdatum', 'kind' => 'line', 'x_mm' => 45.0, 'top_mm' => 205.1, 'width_mm' => 53.4, 'height_mm' => 6.9, 'font_pt' => 8.0, 'page' => 2],
            ],
            'signatur' => [
                'signature_png' => ['label' => 'Signatur', 'field' => 'signature_png', 'kind' => 'image', 'x_mm' => 25.0, 'top_mm' => 205.0, 'width_mm' => 60.0, 'height_mm' => 15.0, 'page' => 2],
                'signature_date' => ['label' => 'P\xc3\xa5skrivet datum', 'field' => 'signature_date', 'kind' => 'line', 'x_mm' => 25.0, 'top_mm' => 222.0, 'width_mm' => 40.0, 'height_mm' => 8.0, 'font_pt' => 8.0, 'page' => 2],
                'namnfortydligande' => ['label' => 'Namnf\xf6rtydligande', 'field' => 'namnfortydligande', 'kind' => 'line', 'x_mm' => 24.4, 'top_mm' => 235.7, 'width_mm' => 150.0, 'height_mm' => 8.0, 'font_pt' => 8.0, 'page' => 2],
            ],
        ],
    ];

    $slug = overlatelse_bolag_slug($bolag);
    $globalMaps = $GLOBALS['overlatelseavtal_field_maps'] ?? null;
    if (is_array($globalMaps) && isset($globalMaps[$slug]) && is_array($globalMaps[$slug])) {
        return $globalMaps[$slug];
    }
    return $maps[$slug] ?? $maps['trygg-hansa'];
}

/**
 * Draws a centred tick inside a checkbox when the field value contains the
 * checkbox label (case-insensitive). Used by the Länsförsäkringar template's
 * Fabrikat checkboxes; empty or non-matching values leave the box untouched.
 */
function overlatelse_pdf_mark(FPDF $pdf, mixed $value, float $xMm, float $topMm, float $widthMm, float $heightMm, string $label): void
{
    $text = strtolower(trim((string) $value));
    $label = strtolower(trim($label));
    if ($text === '' || $label === '' || strpos($text, $label) === false) {
        return;
    }
    $size = min(9.0, ($heightMm * 72.0 / 25.4) * 0.82);
    $pdf->SetFont('Arial', '', max(3.0, $size));
    $pdf->SetXY($xMm, $topMm);
    $pdf->Cell($widthMm, $heightMm, 'X', 0, 0, 'C', false, '', false);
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
 * Finds the rendered PNG backgrounds for a template, one per page.
 * Page 1 is <slug>.png and page 2 (when the template has one) is
 * <slug>-p2.png; both are committed renders of the uploaded template PDF.
 *
 * @return array<int, string> page number (1-based) => PNG path
 */
function overlatelseavtal_find_backgrounds(string $templatePath, string $bolag): array
{
    $root = realpath(dirname(__DIR__));
    if ($root === false) {
        return [];
    }
    $slug = overlatelse_bolag_slug($bolag);
    $slugAlt = preg_replace('/[^a-z0-9]+/', '-', strtolower($bolag));
    $backgrounds = [];
    foreach ([1, 2] as $page) {
        $suffix = $page === 1 ? '' : '-p' . $page;
        $candidates = [
            $root . '/png/overlatelseavtal/' . $slug . $suffix . '.png',
            $root . '/png/overlatelseavtal/' . $slugAlt . $suffix . '.png',
        ];
        foreach ($candidates as $candidate) {
            if (is_file($candidate) && !is_link($candidate) && filesize($candidate) > 10000) {
                $backgrounds[$page] = $candidate;
                break;
            }
        }
        if (!isset($backgrounds[$page])) {
            // A missing page-2 render means the template has no second page
            // with fillable content; page 1 is still required.
            break;
        }
    }
    // FPDF cannot import a PDF page as an image, so rendered PNG templates
    // are required; the PDF itself only verifies template presence.
    return $backgrounds;
}

/**
 * Finds the rendered PNG background for the first template page (legacy).
 */
function overlatelseavtal_find_background(string $templatePath, string $bolag): string
{
    $backgrounds = overlatelseavtal_find_backgrounds($templatePath, $bolag);
    return $backgrounds[1] ?? '';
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

    $backgrounds = overlatelseavtal_find_backgrounds($templatePath, $bolag);
    if (!isset($backgrounds[1])) {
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
        $pdf->Image($backgrounds[1], 0, 0, 210, 297, 'PNG');
        $pdf->SetTextColor(20, 34, 46);
        $pdf->SetFont('Arial', '', 8.5);

        $map = overlatelseavtal_field_map_for($bolag);
        // Collect field specs grouped by template page, then write each page's
        // background and values in order.
        $specsByPage = [1 => []];
        foreach ($map as $section) {
            if (!is_array($section)) {
                continue;
            }
            foreach ($section as $spec) {
                if (!is_array($spec) || !isset($spec['field'])) {
                    continue;
                }
                $page = max(1, (int) ($spec['page'] ?? 1));
                if (!isset($specsByPage[$page])) {
                    $specsByPage[$page] = [];
                }
                $specsByPage[$page][] = $spec;
            }
        }
        $pagesToRender = array_values(array_unique(array_keys($specsByPage)));
        sort($pagesToRender);
        foreach ($pagesToRender as $page) {
            if ($page > 1) {
                if (!isset($backgrounds[$page])) {
                    $failureCode = 'overlatelse.template_missing';
                    $failureFields = [];
                    throw new RuntimeException('Missing rendered background for template page ' . $page);
                }
                $pdf->AddPage();
                $pdf->Image($backgrounds[$page], 0, 0, 210, 297, 'PNG');
            }
            foreach ($specsByPage[$page] as $spec) {
                $field = (string) $spec['field'];
                $kind = (string) ($spec['kind'] ?? 'line');
                $value = $data[$field] ?? '';
                if ($kind === 'mark') {
                    overlatelse_pdf_mark(
                        $pdf,
                        $value,
                        (float) ($spec['x_mm'] ?? 0.0),
                        (float) ($spec['top_mm'] ?? 0.0),
                        (float) ($spec['width_mm'] ?? 5.0),
                        (float) ($spec['height_mm'] ?? 5.0),
                        isset($spec['label']) ? (string) $spec['label'] : $field
                    );
                    continue;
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
                $sigPage = is_array($sigSpec) ? max(1, (int) ($sigSpec['page'] ?? 1)) : 1;
                if ($sigPage > 1 && $sigPage !== $pdf->PageNo()) {
                    $pdf->AddPage();
                    if (isset($backgrounds[$sigPage])) {
                        $pdf->Image($backgrounds[$sigPage], 0, 0, 210, 297, 'PNG');
                    }
                }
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
