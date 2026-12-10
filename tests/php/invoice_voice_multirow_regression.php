<?php
declare(strict_types=1);
// Regression test for the multi-row voice dictation parser (parseRows).
$src = file_get_contents(__DIR__ . '/../../assets/invoice_voice.js');
$n = 0;
$assert = static function (bool $ok, string $message) use (&$n): void {
    $n++;
    if (!$ok) throw new RuntimeException($message);
};

// The module must expose parseRows alongside the existing parser API.
$assert(str_contains($src, 'parseRows'), 'invoice_voice.js must export parseRows');
$assert(str_contains($src, 'splitRows'), 'invoice_voice.js must implement splitRows');
$assert(str_contains($src, 'parseMultiRow'), 'invoice_voice.js must implement parseMultiRow');

// Parse the module in Node and exercise the documented dictation forms.
$asset = realpath(__DIR__ . '/../../assets/invoice_voice.js');
$script = '
const api = require(' . json_encode($asset) . ');
const cases = [
  ["Laxsjö kommun referens Centralskolan, glasreparation 750,01 kr, miljöavgift 750,01 kr, körbilavgift 750 kr",
   { customer: "Laxsjö kommun", reference: "Centralskolan", rows: 3, first: { name: "glasreparation", qty: "1", unit: "st", price: "750.01" }, lastPrice: "750" }],
  ["kund Laxsjö kommun referens Centralskolan, glasreparation 750,01 kr, miljöavgift 750,01 kr, körbilavgift 750 kr",
   { customer: "Laxsjö kommun", reference: "Centralskolan", rows: 3 }],
  ["glasreparation 750,01 kr",
   { rows: 0 }],
  ["glasreparation två stycken 750,01 kr, miljöavgift 750 kr",
   { rows: 2, firstQty: "2" }],
  ["glasreparation 2 st 750 kr, miljöavgift 750 kr",
   { rows: 2, firstQty: "2" }]
];
const out = [];
for (const [text, expected] of cases) {
  const r = api.parseRows(text);
  out.push({
    text,
    customer: r.customer, reference: r.reference,
    rows: r.rows.length,
    first: r.rows[0] || null,
    lastPrice: r.rows.length ? r.rows[r.rows.length - 1].price : null
  });
}
console.log(JSON.stringify(out));
';
file_put_contents(__DIR__ . '/.multirow-parse.js', $script);
$json = shell_exec('node ' . escapeshellarg(__DIR__ . '/.multirow-parse.js') . ' ' . escapeshellarg(__DIR__ . '/../../assets/invoice_voice.js'));
@unlink(__DIR__ . '/.multirow-parse.js');
$assert($json !== null && $json !== '', 'Node must evaluate the parser module');
$result = json_decode((string) $json, true);
$assert(is_array($result) && count($result) === 5, 'All five parse cases must be returned');

$expected = [
    ['customer' => 'Laxsjö kommun', 'reference' => 'Centralskolan', 'rows' => 3, 'first' => ['name' => 'glasreparation', 'qty' => '1', 'unit' => 'st', 'price' => '750.01'], 'lastPrice' => '750'],
    ['customer' => 'Laxsjö kommun', 'reference' => 'Centralskolan', 'rows' => 3],
    ['rows' => 0],
    ['rows' => 2, 'firstQty' => '2'],
    ['rows' => 2, 'firstQty' => '2'],
];
foreach ($result as $i => $case) {
    $exp = $expected[$i];
    if (isset($exp['customer'])) { $assert(($case['customer'] ?? '') === $exp['customer'], "Case $i: customer must be " . $exp['customer']); }
    if (isset($exp['reference'])) { $assert(($case['reference'] ?? '') === $exp['reference'], "Case $i: reference must be " . $exp['reference']); }
    if (isset($exp['rows'])) { $assert($case['rows'] === $exp['rows'], "Case $i: expected " . $exp['rows'] . " rows, got " . $case['rows']); }
    if (isset($exp['first'])) { $assert($case['first'] === $exp['first'], "Case $i: first row mismatch: " . json_encode($case['first'])); }
    if (isset($exp['lastPrice'])) { $assert(($case['lastPrice'] ?? '') === $exp['lastPrice'], "Case $i: last price must be " . $exp['lastPrice']); }
    if (isset($exp['firstQty'])) { $assert(($case['first']['qty'] ?? '') === $exp['firstQty'], "Case $i: first qty must be " . $exp['firstQty']); }
}

// The decimal comma (750,01) must never be treated as a row separator.
$decimal = shell_exec('node -e "global.window = {}; require(process.argv[1]); const r = global.window.InvoiceVoice.parseRows(\'glasreparation 750,01 kr, miljöavgift 750,01 kr\'); console.log(r.rows.length)" ' . escapeshellarg(__DIR__ . '/../../assets/invoice_voice.js'));
$assert(trim((string) $decimal) === '2', 'Decimal commas must not split rows: got ' . trim((string) $decimal));

// invoice.php must wire the multi-row flow into parse() and acceptSpeech().
$invoice = file_get_contents(__DIR__ . '/../../tabs/invoice.php');
$assert(str_contains($invoice, 'applyMultiRows'), 'invoice.php must implement applyMultiRows');
$assert(str_contains($invoice, 'window.InvoiceVoice.parseRows'), 'invoice.php must call parseRows');
$assert(str_contains($invoice, 'multiRowParseHandled'), 'invoice.php must guard the single-row path after multi-row application');
$assert(str_contains($invoice, 'id="voice-labeled-help"'), 'voice help text must be present');

echo 'PASS: ' . $n . ' invoice voice multi-row checks.' . PHP_EOL;
