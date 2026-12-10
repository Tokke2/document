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

echo 'PASS: ' . $n . ' invoice voice section-command layout checks.' . PHP_EOL;
