<?php
declare(strict_types=1);

/**
 * includes/protocol_import.php — Convert an uploaded service-protocol document
 * (Word .docx or text-based .pdf) into pre-filled service-protocol form data.
 *
 * The module is deliberately self-contained: it only uses PHP extensions that
 * are already required by the portal (zip, dom/xml for docx; zlib for pdf
 * content streams). It never executes document content and never writes to
 * storage on its own — the caller (the upload action) owns persistence.
 *
 * Extraction returns a normalised structure:
 *   [
 *     'lines'    => list<string>,   // text lines in reading order
 *     'tables'   => list<list<string>>, // table rows (each a list of cell text)
 *     'text'     => string,         // full text blob
 *     'format'   => 'docx'|'pdf',
 *     'quality'  => 'full'|'partial'|'empty',
 *   ]
 * The field mapping (portal_protocol_import_fields) turns that into the form
 * values the protocol wizard understands.
 */

/** Recognised upload extensions, mapped to their parser. */
function portal_protocol_import_extension(string $filename): string
{
    $name = basename($filename);
    $pos = strrpos($name, '.');
    if ($pos === false) {
        return '';
    }
    $ext = strtolower(substr($name, $pos + 1));
    return $ext === 'docx' || $ext === 'pdf' ? $ext : '';
}

/** Maximum accepted upload size (16 MB) — generous for text service protocols. */
function portal_protocol_import_max_bytes(): int
{
    return 16 * 1024 * 1024;
}

/** MIME sniff helper used only to reject obviously wrong uploads. */
function portal_protocol_import_looks_like(string $bytes, string $ext): bool
{
    if ($ext === 'docx') {
        // docx is a zip; the first two bytes are PK.
        return strlen($bytes) >= 4 && substr($bytes, 0, 2) === 'PK';
    }
    if ($ext === 'pdf') {
        return strlen($bytes) >= 5 && substr($bytes, 0, 5) === '%PDF-';
    }
    return false;
}

/* -------------------------------------------------------------------------
 * DOCX parsing
 * ---------------------------------------------------------------------- */

/**
 * Parse a .docx file into normalised text lines and tables.
 * Returns false when the file is not a readable docx.
 */
function portal_protocol_import_parse_docx(string $path): array|false
{
    if (!is_file($path) || is_link($path)) {
        return false;
    }
    if (!class_exists('ZipArchive')) {
        return false;
    }
    $zip = new ZipArchive();
    $opened = $zip->open($path, ZipArchive::RDONLY | (defined('ZipArchive::CHECKCONS') ? ZipArchive::CHECKCONS : 0));
    if ($opened !== true) {
        $zip->close();
        return false;
    }
    $xmlName = 'word/document.xml';
    $xmlIndex = $zip->locateName($xmlName);
    if ($xmlIndex === false) {
        $zip->close();
        return false;
    }
    $xml = $zip->getFromIndex($xmlIndex);
    $zip->close();
    if (!is_string($xml) || $xml === '') {
        return false;
    }

    $previous = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->preserveWhiteSpace = false;
    $dom->formatOutput = false;
    if (!$dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS)) {
        libxml_use_internal_errors($previous);
        return false;
    }
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    $body = $dom->getElementsByTagNameNS($ns, 'body')->item(0);
    if ($body === null) {
        return false;
    }

    $lines = [];
    $tables = [];
    /** Collect the visible text of one paragraph (concatenating runs). */
    $paragraphText = static function (DOMElement $p) use ($ns): string {
        $text = '';
        foreach ($p->getElementsByTagNameNS($ns, 't') as $t) {
            $text .= $t->textContent ?? '';
        }
        // Tabs and line breaks become separators so table cells split cleanly.
        foreach ($p->getElementsByTagNameNS($ns, 'tab') as $tab) {
            $text = str_replace("\t", ' ', $text);
        }
        foreach ($p->getElementsByTagNameNS($ns, 'br') as $br) {
            $text = str_replace("\n", ' ', $text);
        }
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    };

    foreach ($body->childNodes as $node) {
        if ($node instanceof DOMElement) {
            $local = $node->localName;
            if ($local === 'p') {
                $text = $paragraphText($node);
                if ($text !== '') {
                    $lines[] = $text;
                }
            } elseif ($local === 'tbl') {
                $rows = [];
                foreach ($node->getElementsByTagNameNS($ns, 'tr') as $tr) {
                    $cells = [];
                    foreach ($tr->getElementsByTagNameNS($ns, 'tc') as $tc) {
                        $cellText = [];
                        foreach ($tc->getElementsByTagNameNS($ns, 'p') as $cp) {
                            $cellText[] = $paragraphText($cp);
                        }
                        $cells[] = implode(' ', array_filter($cellText, static fn(string $s): bool => $s !== ''));
                    }
                    if ($cells !== []) {
                        $rows[] = $cells;
                    }
                }
                if ($rows !== []) {
                    $tables[] = $rows;
                }
            }
        }
    }

    $text = implode("\n", $lines);
    $quality = $text !== '' ? 'full' : 'empty';
    return [
        'lines' => $lines,
        'tables' => $tables,
        'text' => $text,
        'format' => 'docx',
        'quality' => $quality,
    ];
}

/* -------------------------------------------------------------------------
 * PDF parsing (text-based PDFs only)
 * ---------------------------------------------------------------------- */

/**
 * Parse a text-based .pdf file into normalised text lines.
 *
 * The extractor walks content streams, decompresses FlateDecode streams with
 * zlib, and reconstructs text from the Tj/TJ operators while treating T* and
 * positioning operators (Td/TD/Tm) as line boundaries. Scanned/image-only PDFs
 * and CID-font PDFs without a usable ToUnicode map cannot be converted; the
 * caller reports the partial/empty quality so the user can type manually.
 *
 * Returns false only when the file is not a readable PDF.
 */
function portal_protocol_import_parse_pdf(string $path): array|false
{
    if (!is_file($path) || is_link($path)) {
        return false;
    }
    $bytes = @file_get_contents($path);
    if (!is_string($bytes) || $bytes === '' || substr($bytes, 0, 5) !== '%PDF-') {
        return false;
    }

    $streams = portal_protocol_import_pdf_streams($bytes);
    $chunks = [];
    foreach ($streams as $stream) {
        if (!is_string($stream) || $stream === '') {
            continue;
        }
        // Only parse streams that look like page content.
        if (strpos($stream, 'BT') === false && strpos($stream, 'Tj') === false && strpos($stream, 'TJ') === false) {
            continue;
        }
        $text = portal_protocol_import_pdf_content_text($stream);
        if ($text !== '') {
            $chunks[] = $text;
        }
    }

    $text = implode("\n", $chunks);
    $lines = preg_split('/\r?\n/', $text) ?: [];
    $lines = array_values(array_filter(array_map('trim', $lines), static fn(string $s): bool => $s !== ''));

    $quality = $text !== '' ? 'full' : 'empty';
    return [
        'lines' => $lines,
        'tables' => [],
        'text' => $text,
        'format' => 'pdf',
        'quality' => $quality,
    ];
}

/** Extract raw (possibly compressed) stream bodies from a PDF byte string. */
function portal_protocol_import_pdf_streams(string $pdf): array
{
    $streams = [];
    $offset = 0;
    $len = strlen($pdf);
    while (($start = strpos($pdf, 'stream', $offset)) !== false) {
        $after = $start + 6;
        // Skip the EOL that follows the stream keyword.
        if ($after < $len && ($pdf[$after] === "\r" || $pdf[$after] === "\n")) {
            $after++;
            if ($after < $len && ($pdf[$after] === "\r" || $pdf[$after] === "\n")) {
                $after++;
            }
        }
        $end = strpos($pdf, 'endstream', $after);
        if ($end === false) {
            break;
        }
        $body = substr($pdf, $after, $end - $after);
        // Trim a trailing EOL before endstream.
        $body = preg_replace('/[\r\n]+$/', '', $body) ?? $body;

        // Look back for the object's filter declaration.
        $objStart = strrpos($pdf, 'obj', $start);
        $header = $objStart !== false ? substr($pdf, $objStart, $start - $objStart) : '';
        if (preg_match('/\/Filter\s*\/\s*(\w+)/', $header, $m) === 1) {
            $filter = strtoupper($m[1]);
            if ($filter === 'FLATEDECODE') {
                $decoded = @gzuncompress($body);
                if (is_string($decoded) && $decoded !== '') {
                    $streams[] = $decoded;
                }
            }
        } else {
            // No filter — try flate anyway (some producers omit it incorrectly),
            // otherwise use the raw body.
            $decoded = @gzuncompress($body);
            $streams[] = is_string($decoded) && $decoded !== '' ? $decoded : $body;
        }
        $offset = $end + 9;
    }
    return $streams;
}

/**
 * Tokenise a PDF content stream and return the reconstructed text.
 * Handles literal (..) and hex (<..>) strings, Tj/TJ/'/", and line breaks.
 */
function portal_protocol_import_pdf_content_text(string $stream): string
{
    $out = '';
    $len = strlen($stream);
    $i = 0;
    $inText = false;
    // Track the current text baseline so Td/Tm moves can signal a new line.
    $curY = null;
    $lastY = null;
    $pendingLineBreak = false;

    while ($i < $len) {
        $ch = $stream[$i];

        if ($ch === '(' || $ch === '<') {
            // Read a string (literal or hex) that may span a text-showing op.
            if ($ch === '<') {
                $end = strpos($stream, '>', $i);
                if ($end === false) {
                    break;
                }
                $hex = substr($stream, $i + 1, $end - $i - 1);
                $i = $end + 1;
                $out .= portal_protocol_import_pdf_decode_hex($hex);
            } else {
                $depth = 1;
                $j = $i + 1;
                $literal = '';
                while ($j < $len && $depth > 0) {
                    $c = $stream[$j];
                    if ($c === '\\') {
                        $next = $stream[$j + 1] ?? '';
                        $map = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\b", 'f' => "\f", '(' => '(', ')' => ')', '\\' => '\\'];
                        if (isset($map[$next])) {
                            $literal .= $map[$next];
                            $j += 2;
                            continue;
                        }
                        if ($next === 'u' || $next === 'U') {
                            $hexLen = $next === 'u' ? 4 : 2;
                            $hex = substr($stream, $j + 2, $hexLen);
                            if (preg_match('/^[0-9A-Fa-f]{1,' . $hexLen . '}$/', $hex) === 1) {
                                $literal .= chr(hexdec($hex));
                                $j += 2 + $hexLen;
                                continue;
                            }
                        }
                        // Unknown escape: keep the char literally.
                        $literal .= $c;
                        $j++;
                        continue;
                    }
                    if ($c === '(') {
                        $depth++;
                    } elseif ($c === ')') {
                        $depth--;
                        if ($depth === 0) {
                            break;
                        }
                    }
                    $literal .= $c;
                    $j++;
                }
                $i = $j + 1;
                $out .= $literal;
            }
            // A string is usually shown by a following Tj/TJ; we've appended it
            // immediately which preserves reading order for simple documents.
            continue;
        }

        if ($ch === '%') {
            // Comment to end of line.
            $nl = strpos($stream, "\n", $i);
            $i = $nl === false ? $len : $nl + 1;
            continue;
        }

        // Skip whitespace between tokens.
        if ($ch === ' ' || $ch === "\t" || $ch === "\r" || $ch === "\n") {
            $i++;
            continue;
        }

        // Match a number (for positioning operators we only care about values).
        if (($ch >= '0' && $ch <= '9') || $ch === '-' || $ch === '+' || $ch === '.') {
            $start = $i;
            while ($i < $len && (($stream[$i] >= '0' && $stream[$i] <= '9') || $stream[$i] === '-' || $stream[$i] === '+' || $stream[$i] === '.')) {
                $i++;
            }
            // Read the operator that follows; if it's a positioning op, note a
            // line break. We do this by peeking ahead.
            $opStart = $i;
            while ($i < $len && ($stream[$i] === ' ' || $stream[$i] === "\t" || $stream[$i] === "\r" || $stream[$i] === "\n")) {
                $i++;
            }
            $op = '';
            while ($i < $len && (ctype_alpha($stream[$i]) || $stream[$i] === '*')) {
                $op .= $stream[$i];
                $i++;
            }
            if ($op === 'Tm' || $op === 'Td' || $op === 'TD' || $op === 'T*') {
                $pendingLineBreak = true;
            }
            continue;
        }

        // Match a name (/Name) — skip it.
        if ($ch === '/') {
            $i++;
            while ($i < $len && (ctype_alnum($stream[$i]) || $stream[$i] === '_')) {
                $i++;
            }
            continue;
        }

        // Match an operator.
        $op = '';
        while ($i < $len && (ctype_alpha($stream[$i]) || $stream[$i] === '*')) {
            $op .= $stream[$i];
            $i++;
        }
        if ($op === 'BT') {
            $inText = true;
            $curY = null;
            $lastY = null;
        } elseif ($op === 'ET') {
            $inText = false;
            $curY = null;
            $lastY = null;
        } elseif ($op === 'T*') {
            $pendingLineBreak = true;
        } elseif ($op === 'Td' || $op === 'TD' || $op === 'Tm') {
            $pendingLineBreak = true;
        } elseif ($op === 'Tj' || $op === 'TJ' || $op === "'" || $op === '"') {
            if ($pendingLineBreak && $out !== '' && $out[strlen($out) - 1] !== "\n") {
                $out .= "\n";
            }
            $pendingLineBreak = false;
        }
    }

    // Normalise whitespace within lines but keep line structure.
    $out = preg_replace('/[ \t]+/u', ' ', $out) ?? $out;
    return trim($out);
}

/** Decode a PDF hex string, detecting UTF-16BE (BOM or high bytes). */
function portal_protocol_import_pdf_decode_hex(string $hex): string
{
    $hex = preg_replace('/[^0-9A-Fa-f]/', '', $hex) ?? '';
    if (strlen($hex) % 2 !== 0) {
        $hex .= '0';
    }
    $raw = '';
    for ($i = 0; $i < strlen($hex); $i += 2) {
        $raw .= chr(hexdec(substr($hex, $i, 2)));
    }
    // UTF-16BE with BOM, or many high bytes → decode as UTF-16BE.
    if (substr($raw, 0, 2) === "\xFE\xFF") {
        return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
    }
    if (substr($raw, 0, 2) === "\xFF\xFE") {
        return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
    }
    $high = 0;
    $len = strlen($raw);
    for ($i = 0; $i < $len; $i++) {
        if (ord($raw[$i]) >= 0x80) {
            $high++;
        }
    }
    if ($len >= 2 && $high >= (int) max(1, $len / 3)) {
        return @mb_convert_encoding($raw, 'UTF-8', 'UTF-16BE');
    }
    return $raw;
}

/* -------------------------------------------------------------------------
 * Orchestration + field mapping
 * ---------------------------------------------------------------------- */

/**
 * Extract a normalised structure from an uploaded document.
 * Returns false for unsupported/unreadable files.
 */
function portal_protocol_import_extract(string $path, string $filename): array|false
{
    $ext = portal_protocol_import_extension($filename);
    if ($ext === '') {
        return false;
    }
    return $ext === 'docx'
        ? portal_protocol_import_parse_docx($path)
        : portal_protocol_import_parse_pdf($path);
}

/**
 * Map extracted document content to protocol form field values.
 *
 * Field detection uses Swedish and English label keywords, scanning both the
 * free text lines and any table rows. Items are collected from tables whose
 * header row mentions article/quantity, and from free-text lines that look like
 * "article x quantity" entries.
 */
function portal_protocol_import_fields(array $extracted): array
{
    $fields = [
        'reg' => '',
        'date' => '',
        'km' => '',
        'customer' => '',
        'tech' => '',
        'description' => '',
        'items' => [],
    ];

    $lines = is_array($extracted['lines'] ?? null) ? $extracted['lines'] : [];
    $tables = is_array($extracted['tables'] ?? null) ? $extracted['tables'] : [];

    // Build a lower-cased lookup of "label: value" and "label value" lines.
    $labelMap = [
        'reg' => ['reg', 'regnr', 'registrering', 'registreringsnr', 'nummer', 'nr', 'id'],
        'date' => ['datum', 'date', 'dag'],
        'km' => ['km', 'kilometer', 'mätarställning', 'odometer', 'mileage', 'mätar'],
        'customer' => ['kund', 'customer', 'företag', 'company', 'organisation', 'org'],
        'tech' => ['tekniker', 'technician', 'mekaniker', 'mechanic', 'makinist', 'åtare'],
        'description' => ['beskrivning', 'description', 'arbetsbeskrivning', 'kommentar', 'note', 'observerat'],
    ];
    // Longer/more specific labels first so "regnr" wins over "nr".
    uasort($labelMap, static fn(array $a, array $b): int => count($b) <=> count($a));

    foreach ($lines as $line) {
        $lower = mb_strtolower($line, 'UTF-8');
        foreach ($labelMap as $field => $labels) {
            if ($fields[$field] !== '') {
                continue;
            }
            foreach ($labels as $label) {
                // "label: value" or "label = value" or "label value".
                if (preg_match('/(?:^|[\s,;])' . preg_quote($label, '/') . '\s*[:=]?\s*(.+)$/iu', $line, $m) === 1) {
                    $value = trim($m[1]);
                    if ($value !== '' && $value !== $label) {
                        $fields[$field] = $value;
                    }
                    break 2;
                }
            }
        }
    }

    // Normalise the extracted values to protocol field conventions.
    $fields['reg'] = strtoupper(preg_replace('/[^A-Z0-9 -]/i', '', $fields['reg']) ?? '');
    if ($fields['reg'] !== '' && strlen($fields['reg']) > 12) {
        $fields['reg'] = substr($fields['reg'], 0, 12);
    }
    if ($fields['date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fields['date'])) {
        // Try to parse a few common date shapes into YYYY-MM-DD.
        $parsed = portal_protocol_import_parse_date($fields['date']);
        $fields['date'] = $parsed;
    }
    if ($fields['km'] !== '') {
        $km = preg_replace('/[\s    ]+/u', '', $fields['km']);
        $km = preg_replace('/[^0-9]/', '', $km ?? '');
        $fields['km'] = is_string($km) ? $km : '';
    }
    foreach (['customer', 'tech', 'description'] as $field) {
        if ($fields[$field] !== '') {
            $fields[$field] = substr(trim(preg_replace('/\s+/u', ' ', $fields[$field]) ?? ''), 0, $field === 'description' ? 5000 : ($field === 'customer' ? 180 : 120));
        }
    }

    // Collect items: prefer tables with recognisable headers.
    $items = portal_protocol_import_extract_items($tables, $lines);
    $fields['items'] = $items;

    return $fields;
}

/** Try to coerce a loose date string into YYYY-MM-DD, or '' when unparseable. */
function portal_protocol_import_parse_date(string $value): string
{
    $value = trim($value);
    if (preg_match('/\A(\d{4})-(\d{1,2})-(\d{1,2})\z/', $value, $m) === 1) {
        return sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
    }
    if (preg_match('/\A(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{2,4})\z/', $value, $m) === 1) {
        $a = (int) $m[1];
        $b = (int) $m[2];
        $c = (int) $m[3];
        $year = $c < 100 ? 2000 + $c : $c;
        // Either day.month or month.day; accept whichever is valid.
        if ($a >= 1 && $a <= 12 && $b >= 1 && $b <= 31) {
            return sprintf('%04d-%02d-%02d', $year, $a, $b);
        }
        if ($b >= 1 && $b <= 12 && $a >= 1 && $a <= 31) {
            return sprintf('%04d-%02d-%02d', $year, $b, $a);
        }
    }
    if (preg_match('/\A(\d{1,2})\s+(januari|februari|mars|april|maj|juni|juli|augusti|september|oktober|november|december)\s+(\d{4})\z/iu', $value, $m) === 1) {
        $months = ['januari' => 1, 'februari' => 2, 'mars' => 3, 'april' => 4, 'maj' => 5, 'juni' => 6, 'juli' => 7, 'augusti' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'december' => 12];
        $month = $months[mb_strtolower($m[2], 'UTF-8')] ?? 1;
        return sprintf('%04d-%02d-%02d', (int) $m[3], $month, (int) $m[1]);
    }
    return '';
}

/**
 * Collect protocol item rows from table-less text (PDFs) by detecting a header
 * sequence such as "Artikel / Antal / Spec" and grouping the following data
 * cells into rows. Returns a list of ['art','qty','spec'] arrays.
 */
function portal_protocol_import_lines_items(array $lines): array
{
    $articleKeywords = ['artikel', 'art', 'artikelnr', 'beskrivning', 'moment', 'arbete', 'work', 'item', 'artiklar', 'material', 'arbetsmoment'];
    $qtyKeywords = ['antal', 'qty', 'quantity', 'amount', 'styck', 'st', 'timmar', 'quantitet', 'beregning'];
    $specKeywords = ['spec', 'specifikation', 'teknisk', 'specification', 'detail', 'kommentar', 'beskrivning'];

    $lines = array_values(array_filter(array_map(static fn(string $s): string => trim($s), $lines), static fn(string $s): bool => $s !== ''));
    $count = count($lines);

    // Find the start of a header sequence: a run of 2–6 consecutive lines
    // that are all short, standalone header labels (no "label: value").
    $isHeaderLabel = static function (string $line, array $keywords): bool {
        if ($line === '' || strlen($line) > 20 || strpos($line, ':') !== false) {
            return false;
        }
        return portal_protocol_import_matches($line, $keywords);
    };
    $headerStart = null;
    $headerLen = 0;
    for ($i = 0; $i < $count; $i++) {
        $lower = mb_strtolower($lines[$i], 'UTF-8');
        if (!$isHeaderLabel($lower, $articleKeywords)
            && !$isHeaderLabel($lower, $qtyKeywords)
            && !$isHeaderLabel($lower, $specKeywords)) {
            continue;
        }
        // Try to extend a header run from this line.
        $j = $i;
        $len = 0;
        while ($j < $count && $len < 6) {
            $l = mb_strtolower($lines[$j], 'UTF-8');
            if (!$isHeaderLabel($l, $articleKeywords)
                && !$isHeaderLabel($l, $qtyKeywords)
                && !$isHeaderLabel($l, $specKeywords)) {
                break;
            }
            $len++;
            $j++;
        }
        if ($len >= 2 && ($headerStart === null || $len > $headerLen)) {
            $headerStart = $i;
            $headerLen = $len;
        }
        if ($headerLen >= 2 && $len >= $headerLen) {
            break;
        }
    }
    if ($headerStart === null || $headerLen < 2) {
        return [];
    }

    // Map header positions to art/qty/spec columns.
    $artPos = null;
    $qtyPos = null;
    $specPos = null;
    for ($k = 0; $k < $headerLen; $k++) {
        $l = mb_strtolower($lines[$headerStart + $k], 'UTF-8');
        if ($artPos === null && portal_protocol_import_matches($l, $articleKeywords)) {
            $artPos = $k;
        }
        if ($qtyPos === null && portal_protocol_import_matches($l, $qtyKeywords)) {
            $qtyPos = $k;
        }
        if ($specPos === null && portal_protocol_import_matches($l, $specKeywords) && $k !== $artPos && $k !== $qtyPos) {
            $specPos = $k;
        }
    }
    if ($artPos === null) {
        $artPos = 0;
    }
    if ($qtyPos === null) {
        $qtyPos = min(1, $headerLen - 1);
    }
    $colCount = $headerLen;

    $items = [];
    $dataStart = $headerStart + $headerLen;
    $pos = $dataStart;
    while ($pos + $artPos < $count) {
        $art = isset($lines[$pos + $artPos]) ? trim((string) $lines[$pos + $artPos]) : '';
        if ($art === '' || strcasecmp($art, 'total') === 0 || strpos(mb_strtolower($art, 'UTF-8'), 'summa') !== false) {
            $pos += $colCount;
            continue;
        }
        $qtyRaw = isset($lines[$pos + $qtyPos]) ? trim((string) $lines[$pos + $qtyPos]) : '';
        $qty = preg_replace('/[^0-9.]/', '', $qtyRaw) ?: '';
        if ($qty === '' || !is_numeric($qty)) {
            $qty = '';
        }
        $spec = '';
        if ($specPos !== null && isset($lines[$pos + $specPos])) {
            $spec = trim((string) $lines[$pos + $specPos]);
        }
        $items[] = ['art' => substr($art, 0, 200), 'qty' => $qty, 'spec' => substr($spec, 0, 300)];
        $pos += $colCount;
    }
    return $items;
}

/**
 * Collect protocol item rows from tables and free-text lines.
 * Returns a list of ['art','qty','spec'] arrays.
 */
function portal_protocol_import_extract_items(array $tables, array $lines): array
{
    $items = [];
    $articleKeywords = ['artikel', 'art', 'artikelnr', 'beskrivning', 'moment', 'arbete', 'work', 'item', 'artiklar', 'material'];
    $qtyKeywords = ['antal', 'qty', 'quantity', 'amount', 'styck', 'st', 'timmar', 'amount', 'quantitet'];
    $specKeywords = ['spec', 'specifikation', 'teknisk', 'specification', 'detail', 'beskrivning', 'kommentar'];

    // 1) Tables: find a header row, then treat following rows as items.
    foreach ($tables as $table) {
        $headerIdx = null;
        $headerCols = [];
        foreach ($table as $rowIdx => $row) {            $cells = array_map(static fn(string $c): string => mb_strtolower($c, 'UTF-8'), $row);
            $hasArticle = false;
            $hasQty = false;
            $hasSpec = false;
            foreach ($cells as $cell) {
                if ($cell === '') {
                    continue;
                }
                foreach ($articleKeywords as $k) {
                    if (strpos($cell, $k) !== false) {
                        $hasArticle = true;
                    }
                }
                foreach ($qtyKeywords as $k) {
                    if (strpos($cell, $k) !== false) {
                        $hasQty = true;
                    }
                }
                foreach ($specKeywords as $k) {
                    if (strpos($cell, $k) !== false) {
                        $hasSpec = true;
                    }
                }
            }
            if ($hasArticle && $hasQty) {
                $headerIdx = $rowIdx;
                $headerCols = $cells;
                break;
            }
        }
        if ($headerIdx === null) {
            // A table with no recognisable header but multiple columns and
            // numeric second column may still be an item table — best effort.
            continue;
        }
        $artIdx = null;
        $qtyIdx = null;
        $specIdx = null;
        foreach ($headerCols as $colIdx => $cell) {
            if ($artIdx === null && $cell !== '' && portal_protocol_import_matches($cell, $articleKeywords)) {
                $artIdx = $colIdx;
            }
            if ($qtyIdx === null && $cell !== '' && portal_protocol_import_matches($cell, $qtyKeywords)) {
                $qtyIdx = $colIdx;
            }
            if ($specIdx === null && $cell !== '' && portal_protocol_import_matches($cell, $specKeywords)) {
                $specIdx = $colIdx;
            }
        }
        if ($artIdx === null) {
            $artIdx = 0;
        }
        if ($qtyIdx === null) {
            $qtyIdx = min(1, count($headerCols) - 1);
        }
        foreach (array_slice($table, $headerIdx + 1) as $row) {
            $art = isset($row[$artIdx]) ? trim((string) $row[$artIdx]) : '';
            if ($art === '' || strcasecmp($art, 'total') === 0 || strpos(mb_strtolower($art, 'UTF-8'), 'summa') !== false) {
                continue;
            }
            $qtyRaw = isset($row[$qtyIdx]) ? trim((string) $row[$qtyIdx]) : '';
            $qty = preg_replace('/[^0-9.]/', '', $qtyRaw) ?: '';
            if ($qty === '' || !is_numeric($qty)) {
                $qty = '';
            }
            $spec = '';
            if ($specIdx !== null && isset($row[$specIdx]) && $specIdx !== $artIdx && $specIdx !== $qtyIdx) {
                $spec = trim((string) $row[$specIdx]);
            }
            $items[] = ['art' => substr($art, 0, 200), 'qty' => $qty, 'spec' => substr($spec, 0, 300)];
        }
    }

    // 1b) PDF (and table-less) documents: reconstruct items from a header
    // sequence. PDF text has one cell per line, so "Artikel / Antal / Spec"
    // appears as consecutive header lines followed by the data cells.
    if ($items === []) {
        $items = portal_protocol_import_lines_items($lines);
    }

    // 2) Free text: lines that look like "article — qty" or "article x qty".
    if ($items === []) {
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || preg_match('/\d{4}-\d{2}-\d{2}/', $trimmed) === 1) {
                continue;
            }
            // "Article 2" or "Article: 2" or "Article x 2" or "Article, 2 st".
            if (preg_match('/^(.+?)[\s,;:]+(?:x|×)?\s*(\d+(?:[.,]\d+)?)\s*(?:st|stycken|timmar|tim|kg|m|km)?$/iu', $trimmed, $m) === 1) {
                $art = trim($m[1]);
                if ($art !== '' && strlen($art) <= 200 && !portal_protocol_import_looks_like_label($art)) {
                    $qty = str_replace(',', '.', $m[2]);
                    $items[] = ['art' => substr($art, 0, 200), 'qty' => $qty, 'spec' => ''];
                }
            }
        }
    }

    // Deduplicate identical (art,spec) rows that came from both sources.
    $seen = [];
    $deduped = [];
    foreach ($items as $item) {
        $key = mb_strtolower($item['art'], 'UTF-8') . '|' . mb_strtolower($item['spec'], 'UTF-8');
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $deduped[] = $item;
    }
    return array_slice($deduped, 0, 100);
}

/** True when a cell text contains any of the given keywords. */
function portal_protocol_import_matches(string $cell, array $keywords): bool
{
    $cell = mb_strtolower($cell, 'UTF-8');
    foreach ($keywords as $k) {
        if (strpos($cell, $k) !== false) {
            return true;
        }
    }
    return false;
}

/** True when a free-text fragment is actually a field label, not an article. */
function portal_protocol_import_looks_like_label(string $text): bool
{
    $lower = mb_strtolower($text, 'UTF-8');
    $labels = ['kund', 'datum', 'reg', 'regnr', 'km', 'tekniker', 'beskrivning', 'customer', 'date', 'technician'];
    foreach ($labels as $label) {
        if ($lower === $label || strpos($lower, $label . ':') === 0) {
            return true;
        }
    }
    return false;
}

/* -------------------------------------------------------------------------
 * Article registration
 * ---------------------------------------------------------------------- */

/**
 * Save the articles from an imported/edited protocol into the service-protocol
 * article register (storage/protocol_articles.json). Existing articles are
 * matched by name+spec and not duplicated.
 *
 * Returns ['saved' => int, 'existing' => int, 'articles' => list].
 */
function portal_protocol_import_save_articles(array $items, bool $force = false): array
{
    $saved = 0;
    $existing = 0;
    $savedArticles = [];
    if (!function_exists('portal_protocol_catalog_save')) {
        return ['saved' => 0, 'existing' => 0, 'articles' => []];
    }
    foreach (array_slice($items, 0, 100) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $name = trim((string) ($item['art'] ?? ''));
        $spec = trim((string) ($item['spec'] ?? ''));
        if ($name === '') {
            continue;
        }
        $name = substr($name, 0, 200);
        $spec = substr($spec, 0, 300);
        // Skip pure numeric/label fragments that are not real articles.
        if (portal_protocol_import_looks_like_label($name) || preg_match('/^[\d\s.,]+$/', $name) === 1) {
            continue;
        }
        $result = portal_protocol_catalog_save(['article' => ['name' => $name, 'spec' => $spec]]);
        if (($result['ok'] ?? false) === true) {
            if (($result['code'] ?? '') === 'exists') {
                $existing++;
            } else {
                $saved++;
            }
            $savedArticles[] = ['name' => $name, 'spec' => $spec, 'id' => (string) ($result['id'] ?? '')];
        }
    }
    return ['saved' => $saved, 'existing' => $existing, 'articles' => $savedArticles];
}
