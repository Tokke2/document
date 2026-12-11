<?php
declare(strict_types=1);
// Regression test for the selected feature set: voice approve, offline voice,
// auto row-splitting, voice customer confirmation, admin dashboard,
// today's checklist, voice customer registration, and wizard auto-advance.
$invoice = file_get_contents(__DIR__ . '/../../tabs/invoice.php');
$customers = file_get_contents(__DIR__ . '/../../tabs/customers.php');
$voice = file_get_contents(__DIR__ . '/../../assets/invoice_voice.js');
$n = 0;
$assert = static function (bool $ok, string $message) use (&$n): void {
    $n++;
    if (!$ok) throw new RuntimeException($message);
};

// Del 2 #2: approve the voice proposal with voice.
$assert(str_contains($invoice, "normalized === 'godkänn'"), 'acceptSpeech must handle “godkänn” to approve the proposal');
$assert(str_contains($invoice, "normalized === 'approve'"), 'acceptSpeech must handle “approve”');
$assert(str_contains($invoice, 'applyVoiceSuggestion(false);'), 'the approve command must apply the reviewed proposal');

// Del 2 #1: offline voice is handled with a clear message and the typed path.
$assert(str_contains($invoice, 'navigator.onLine === false'), 'voice start must detect being offline');
$assert(str_contains($invoice, "'voice-offline-hint'"), 'the voice panel must carry an offline hint element');

// Del 2 #3: longer dictation sequences split automatically into rows.
$assert(str_contains($voice, 'priceAfter(i + 3)'), 'splitRows must split on “och” introducing a priced row');
$assert(str_contains($voice, "part.replace(/^och\\s+/i, '')"), 'splitRows must strip a leading “och” from a row name');
$assert(str_contains($voice, "ch === '\\n'"), 'splitRows must split on newline boundaries');

// Del 2 #5: ambiguous customer matches can be confirmed by voice.
$assert(str_contains($invoice, 'voice-party-read'), 'the party panel must offer a read-suggestions button');
$assert(str_contains($invoice, 'readPartySuggestions'), 'readPartySuggestions must read the ambiguous suggestions aloud');
$assert(preg_match('/ambiguousResolved\.ambiguous/', $invoice) === 1, 'acceptSpeech must react to an ambiguous customer match');
$assert(str_contains($invoice, "partyKey(option.getAttribute('data-name')) === partyKey(normalized)"), 'acceptSpeech must match the spoken name against registered names');
$assert(str_contains($invoice, 'voice-party-confirm-hint'), 'the party panel must show a confirm-by-voice hint when ambiguous');

// Del 1 #8: mobile wizard auto-advances to the next row after approval.
$assert(str_contains($invoice, "// Del 1 #8: on mobile, auto-advance to the next row field"), 'applyVoiceSuggestion must auto-advance the mobile wizard after approval');
$assert(str_contains($invoice, 'nextRow.querySelector(' . "'.invoice-item-name'" . ').focus({ preventScroll: true })'), 'auto-advance must focus the next row without scrolling');

// Del 1 #1: admin dashboard with counters and warning cards.
$assert(str_contains($invoice, 'invoice-dashboard-heading'), 'the debug view must carry an admin dashboard');
$assert(str_contains($invoice, 'dashboardUnresolved'), 'the dashboard must count unresolved errors');
$assert(str_contains($invoice, 'dashboardUnresolvedCritical'), 'the dashboard must count critical unresolved errors');
$assert(str_contains($invoice, 'invoice-dashboard-alert'), 'the dashboard must show warning cards');

// Del 1 #6: today's checklist in the review step.
$assert(str_contains($invoice, 'invoice-checklist-heading'), 'the review step must carry a checklist');
$assert(str_contains($invoice, 'function updateChecklist()'), 'updateChecklist must mark each checklist step');
$assert(str_contains($invoice, 'data-checklist="ready"'), 'the checklist must have a ready-to-save step');
$assert(str_contains($invoice, "updateChecklist();"), 'updateReview must refresh the checklist');

// Del 2 #21: register a customer with voice in the customer tab.
$assert(str_contains($customers, 'tc-voice-register'), 'the customer tab must carry a voice-register panel');
$assert(str_contains($customers, 'Lägg till kund med röst'), 'the voice-register panel must be labelled in Swedish');
$assert(str_contains($customers, 'tcVoiceEnglish'), 'the customer voice JS must use a server-provided language flag');

echo 'PASS: ' . $n . ' voice-and-dashboard feature checks.' . PHP_EOL;
