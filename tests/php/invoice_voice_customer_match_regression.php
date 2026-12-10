<?php
declare(strict_types=1);
// Regression test for linking a slightly unclear dictated customer name to the
// customers registered in the customer register (invoice.php).
$invoice = file_get_contents(__DIR__ . '/../../tabs/invoice.php');
$n = 0;
$assert = static function (bool $ok, string $message) use (&$n): void {
    $n++;
    if (!$ok) throw new RuntimeException($message);
};

$assert(str_contains($invoice, 'function stripAccents'), 'invoice.php must implement stripAccents for accent-tolerant matching');
$assert(str_contains($invoice, 'function partyMatchScore'), 'invoice.php must implement partyMatchScore');
$assert(preg_match('/function resolveParty\(customer, reference\) \{/', $invoice) === 1, 'invoice.php must implement resolveParty');
$assert(preg_match('/matched\s*=\s*[\'"]fuzzy[\'"]/', $invoice) === 1, 'resolveParty must record fuzzy matches');
$assert(str_contains($invoice, "' (namnet tolkades otydligt – kopplat från kundregister)'"), 'the party panel must tell the user about a fuzzy link');
$assert(str_contains($invoice, 'matched === \'fuzzy\''), 'the panel and multi-row flow must use the fuzzy result');

// applyMultiRows must resolve the dictated party through resolveParty so an
// unclear name still links to a registered customer.
$applyBlock = '';
if (preg_match('/function applyMultiRows\(parsed, isAuto\) \{[\s\S]*?\n        \}/', $invoice, $m)) $applyBlock = $m[0];
$assert($applyBlock !== '', 'applyMultiRows must exist');
$assert(str_contains($applyBlock, 'resolveParty(parsed.customer'), 'applyMultiRows must resolve the dictated customer');

// Extract the matching functions from the real file and run them in Node to
// verify the scoring behaviour on typical unclear dictation.
$source = '';
foreach (['function stripAccents', 'function partyMatchScore'] as $fn) {
    if (preg_match('/' . preg_quote($fn, '/') . '\(text\) \{[\s\S]*?\n        \}/', $invoice, $m)) $source .= $m[0] . "\n";
}
$assert($source !== '', 'matching functions must be extractable');
$script = '
' . $source . '
const reg = ["Laxsjö kommun", "Laxsjö fritid", "Stockholms stad", "Göteborg kommun"];
function pick(query) {
  const scored = reg.map(n => ({n, s: partyMatchScore(query, n)})).filter(x => x.s >= 0.6);
  if (!scored.length) return "NONE";
  const best = scored.reduce((a, b) => b.s > a.s ? b : a);
  const tied = scored.filter(x => x.s === best.s);
  return tied.length === 1 ? "LINK " + best.n : "AMBIGUOUS";
}
const out = [pick("Laxsjö kommun"), pick("Laxsjö"), pick("Laxsjo"), pick("Stockholm"), pick("Götebo"), pick("Malmö"), pick("Oslo")];
console.log(JSON.stringify(out));
';
file_put_contents(__DIR__ . '/.party-match.js', $script);
$json = shell_exec('node ' . escapeshellarg(__DIR__ . '/.party-match.js'));
@unlink(__DIR__ . '/.party-match.js');
$assert($json !== null && $json !== '', 'Node must evaluate the extracted matching functions');
$result = json_decode((string) $json, true);
$assert(is_array($result) && count($result) === 7, 'All seven match cases must be returned');
$expected = ['LINK Laxsjö kommun', 'AMBIGUOUS', 'AMBIGUOUS', 'LINK Stockholms stad', 'LINK Göteborg kommun', 'NONE', 'NONE'];
foreach ($expected as $i => $exp) {
    $assert(($result[$i] ?? '') === $exp, "Case $i: expected '$exp', got '" . ($result[$i] ?? '') . "'");
}

echo 'PASS: ' . $n . ' invoice voice customer-match checks.' . PHP_EOL;
