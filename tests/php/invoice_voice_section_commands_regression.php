<?php
declare(strict_types=1);
// Regression test for the simple voice section commands (kund/text/artikel/nästa/repetera).
$invoice = file_get_contents(__DIR__ . '/../../tabs/invoice.php');
$n = 0;
$assert = static function (bool $ok, string $message) use (&$n): void {
    $n++;
    if (!$ok) throw new RuntimeException($message);
};

// acceptSpeech must handle the simple section commands before other parsing.
$assert(preg_match('/function acceptSpeech\(text\) \{/', $invoice) === 1, 'acceptSpeech must exist');
$acceptBlock = '';
if (preg_match('/function acceptSpeech\(text\) \{[\s\S]*?\n        \}/', $invoice, $m)) $acceptBlock = $m[0];
$assert($acceptBlock !== '', 'acceptSpeech block must be extractable');
$assert(preg_match('/normalized === \'repetera\'/', $acceptBlock) === 1, 'acceptSpeech must handle “repetera”');
$assert(preg_match("/normalized === 'kund' \|\| normalized === 'text' \|\| normalized === 'artikel'/", $acceptBlock) === 1, 'acceptSpeech must handle “kund”, “text” and “artikel”');

// runSectionCommand switches the voice target and focuses the right field.
$assert(preg_match('/function runSectionCommand\(command\) \{/', $invoice) === 1, 'runSectionCommand must exist');
$runBlock = '';
if (preg_match('/function runSectionCommand\(command\) \{[\s\S]*?\n        \}/', $invoice, $m)) $runBlock = $m[0];
$assert($runBlock !== '', 'runSectionCommand block must be extractable');
$assert(str_contains($runBlock, "command === 'kund' ? 'customer' : command === 'text' ? 'description' : 'row'"), 'kund/text/artikel must map to customer/description/row targets');
$assert(str_contains($runBlock, "'repetera'"), 'repetera must read aloud');
$assert(str_contains($runBlock, "'nästa'"), 'nästa must move to the next row');
$assert(str_contains($runBlock, "getElementById('invoice-customer')"), 'kund must focus the customer field');
$assert(str_contains($runBlock, "getElementById('invoice-description')"), 'text must focus the description field');
$assert(str_contains($runBlock, "activateStep(command === 'artikel' ? 2 : 1, false)"), 'artikel must open the lines step, kund/text the customer step on mobile');

// The command chips are wired to runSectionCommand.
$assert(preg_match('/\[data-voice-command\]/', $invoice) === 1, 'voice command chips must exist');
$assert(str_contains($invoice, 'addEventListener(\'click\', function () { runSectionCommand(chip.getAttribute(\'data-voice-command\')); })'), 'chips must call runSectionCommand');
foreach (['kund', 'text', 'artikel', 'nästa', 'repetera'] as $cmd) {
    $assert(preg_match('/data-voice-command="' . $cmd . '"/', $invoice) === 1, 'chip for “' . $cmd . '” must exist');
}

// Help texts document the simple commands.
$assert(str_contains($invoice, 'Enkla kommandon'), 'help text must document the simple commands in Swedish');
$assert(str_contains($invoice, 'Simple commands: say “kund”'), 'help text must document the simple commands in English');

// Layout improvements for mobile: larger fields, clearer sections, command chips.
$assert(preg_match('/\.invoice-voice-commands \{ display:flex; flex-wrap:wrap; gap:8px; margin:12px 0; \}/', $invoice) === 1, 'voice command chips must have layout styles');
$assert(preg_match('/\.invoice-voice-chip \{/', $invoice) === 1, 'voice command chips must be styled');
$assert(str_contains($invoice, '.invoice-field input, .invoice-field textarea, .invoice-field select,'), 'mobile field sizing must be improved');
$assert(str_contains($invoice, 'min-height: 56px; padding: 14px 15px;'), 'mobile fields must be taller and more spacious');
$assert(str_contains($invoice, '.invoice-section { margin-top: 24px; }'), 'mobile sections must have clearer spacing');

// Step 1 must be simple: one row for the customer, one row for the reference.
$step1 = '';
if (preg_match('/<section class="invoice-section" aria-labelledby="invoice-customer-heading" data-invoice-step="1">[\s\S]*?<\/section>/', $invoice, $m)) $step1 = $m[0];
$assert($step1 !== '', 'step 1 section must exist');
$assert(substr_count($step1, 'name="i[customer]"') === 1, 'step 1 must have exactly one customer row');
$assert(substr_count($step1, 'name="i[ref]"') === 1, 'step 1 must have exactly one reference row');
$assert(substr_count($step1, 'name="i[description]"') === 1, 'step 1 must keep exactly one description field');
$assert(preg_match('/<details class="invoice-more-fields">/', $step1) === 1, 'step 1 must keep other details in a collapsed details panel');
$assert(str_contains($step1, 'id="invoice-description"'), 'the description field must stay reachable for the “text” command');
$assert(str_contains($step1, 'följer med från kundfliken'), 'the customer help must say the other customer details follow from the customer tab');
$assert(str_contains($step1, 'invoice-register-hidden'), 'step 1 must have hidden register selects for voice matching without a visible duplicate section');
$assert(!str_contains($step1, 'Välj kund och referens från Kundregistret'), 'step 1 must not show a visible duplicate customer dropdown section');

// Autoscroll fix: step changes focus without scrolling the page.
$assert(str_contains($invoice, 'heading.focus({ preventScroll: true })'), 'step heading focus must not autoscroll');
$assert(str_contains($invoice, 'var moreFields = document.querySelector(\'.invoice-more-fields\');'), 'the “text” command must open the more-details panel before focusing');

// Fortnox must not be branded in the app: fields are generic invoice number/date.
$assert(!preg_match('/Fortnox fakturanummer|Fortnox-fakturanummer|Fortnox fakturadatum|i Fortnox|från Fortnox|i Fortnox\.|Fortnox-nr|Fortnox-nummer/', $invoice), 'invoice.php must not brand the invoice fields with Fortnox');
$assert(preg_match('/>Fakturanummer<|' . preg_quote("'Fakturanummer'", '/') . '/', $invoice) === 1, 'the invoice number field must be labelled generically');
$index = file_get_contents(__DIR__ . '/../../index.php');
$assert(!str_contains($index, 'Fortnox-fakturanummer'), 'index.php notifications must not brand invoice fields with Fortnox');
$search = file_get_contents(__DIR__ . '/../../includes/portal_search.php');
$assert(!str_contains($search, "'Fortnox '"), 'global search must not brand invoice numbers with Fortnox');
$email = file_get_contents(__DIR__ . '/../../includes/send_protocol_email.php');
$assert(!str_contains($email, 'i Fortnox'), 'protocol email must not mention Fortnox');

echo 'PASS: ' . $n . ' invoice voice section-command layout checks.' . PHP_EOL;
