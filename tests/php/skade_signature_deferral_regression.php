<?php
declare(strict_types=1);

/**
 * Regression checks for the explicit staff "Save – sign later" workflow:
 * server-side signature intent, deferred email suppression, email-retry
 * guard and the History entry point. No customer data or real PDF is touched.
 * Run: npx --yes @php-wasm/cli tests/php/skade_signature_deferral_regression.php
 */

$source = (string) file_get_contents(__DIR__ . '/../../index.php');
$archive = (string) file_get_contents(__DIR__ . '/../../tabs/archive.php');
$form = (string) file_get_contents(__DIR__ . '/../../tabs/skadeblankett.php');
function extract_signature_policy(string $source): string {
    $start = strpos($source, 'function portal_skade_signature_intent_policy(');
    $end = strpos($source, "\nfunction ", $start + 1);
    if ($start === false || $end === false) throw new RuntimeException('Signature policy function not found');
    return substr($source, $start, $end - $start);
}
eval(extract_signature_policy($source));

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $message) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) $failures[] = $message;
};

$valid = portal_skade_signature_intent_policy('', [], null, false, true);
$check($valid['defer'] === false && $valid['error'] === null, 'A plain staff save keeps the existing signature policy');
$validLater = portal_skade_signature_intent_policy('later', [], null, false, true);
$check($validLater['defer'] === true && $validLater['error'] === null, 'Staff may explicitly save for later signature');
$withSignature = portal_skade_signature_intent_policy('later', ['signature_png' => 'x'], null, false, true);
$check(is_array($withSignature['error']) && ($withSignature['error']['code'] ?? '') === 'skade.signature_required', 'A signature cannot be silently removed by save-for-later');
$dateLater = portal_skade_signature_intent_policy('later', ['signature_date' => '2026-12-02'], null, false, true);
$check(is_array($dateLater['error']) && ($dateLater['error']['fields'] ?? []) === ['signature_date'], 'Deferred saving rejects a pre-filled signature date');
$customerLater = portal_skade_signature_intent_policy('later', [], null, true, true);
$check(is_array($customerLater['error']) && ($customerLater['error']['code'] ?? '') === 'skade.signature_intent_auth_required', 'The public customer route cannot use save-for-later');
$unsignedLater = portal_skade_signature_intent_policy('later', [], null, false, false);
$check(is_array($unsignedLater['error']) && ($unsignedLater['error']['code'] ?? '') === 'skade.signature_intent_auth_required', 'Deferred saving requires authenticated staff');
$signIntent = portal_skade_signature_intent_policy('sign', [], null, false, true);
$check($signIntent['defer'] === false && $signIntent['error'] === null, 'An explicit sign intent remains allowed for staff');

$check(str_contains($source, "'email_status' => \$deferSignature ? 'awaiting_signature' : 'sending'"), 'A deferred save records an awaiting-signature email status');
$check(str_contains($source, "if (\$deferSignature) {\n        \$deferredResult"), 'A deferred save redirects before the email-send path');
$check(str_contains($source, "if (!empty(\$record['signature_pending'])) {\n                \$claimStatus = 'awaiting_signature'"), 'Email retry cannot send a signature-pending record');
$check(str_contains($archive, '$signaturePending = !empty($row[\'signature_pending\'])'), 'History exposes the pending-signature state');
$check(str_contains($archive, 'arc-open-signing'), 'History links a pending record to the signing form');
$check(str_contains($form, 'id="skade-save-sign-later"'), 'The staff form offers an explicit save-for-later control');
$check(str_contains($form, 'id="skade-sign-later-help"'), 'The staff form explains the cross-device signing route');
$check(str_contains($form, 'signature_intent'), 'The form submits the signature intent to the server');

if ($failures) {
    fwrite(STDERR, "FAIL (" . count($failures) . " of $checks checks):\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
echo "PASS: $checks signature deferral policy, redirect, email guard and History checks.\n";
