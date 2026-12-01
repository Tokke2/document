<?php
declare(strict_types=1);
// The shared customer controller is exercised with isolated in-memory data.
session_start();
$_SESSION['tadega_customers_csrf_v1'] = str_repeat('a', 64);
const CUSTOMERS_FILE = 'mock-customers';
$GLOBALS['records'] = [['id'=>'existing', 'name'=>'Anna Andersson', 'phone'=>'0701234567', 'email'=>'', 'references'=>[]]];
$GLOBALS['writes'] = 0;
function load_data(string $path): array { return $GLOBALS['records']; }
function save_data(string $path, array $data): bool { $GLOBALS['writes']++; $GLOBALS['records'] = $data; return true; }
function portal_redirect(string $tab, string $message = ''): never { throw new RuntimeException('mock redirect'); }
function renderCustomer(bool $allowed, array $post = [], array $query = []): string {
    $tcEmbeddedInvoice = true;
    $invoiceCustomerSaveAllowed = $allowed;
    $portalLanguage = 'sv';
    $_GET = $query; $_POST = $post; $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
    ob_start(); include __DIR__ . '/../../tabs/customers.php'; return (string) ob_get_clean();
}
$checks = 0;
function check(bool $v, string $why): void { global $checks; $checks++; if (!$v) throw new RuntimeException($why); }
$token = str_repeat('a',64);
$get = renderCustomer(false, [], ['edit_id'=>'existing']);
check(str_contains($get, 'Lägg till kund') && !str_contains($get, 'name="id" value="existing"'), 'Invoice edit_id must not edit a customer');
check(str_contains($get, 'data-form-dictation') && !str_contains($get, 'name="action" value="delete_customer"'), 'Embedded view has form and no delete action');
$post = ['action'=>'save_customer','csrf_token'=>$token,'id'=>'','name'=>'Ny Kund','phone'=>'0739988776','email'=>'','references'=>[]];
renderCustomer(false, $post); check($GLOBALS['writes'] === 0, 'Controller must explicitly authorize embedded POST');
$bad = $post; $bad['csrf_token']='bad'; renderCustomer(true,$bad); check($GLOBALS['writes'] === 0, 'Bad customer CSRF blocked');
$bad = $post; $bad['phone']='12'; $invalid=renderCustomer(true,$bad); check($GLOBALS['writes'] === 0 && str_contains($invalid, 'minst fem siffror') && str_contains($invalid,'Ny Kund'), 'Invalid submission is retained without a write');
$duplicate=$post; $duplicate['name']='Anna Andersson';
$warning=renderCustomer(true,$duplicate); check($GLOBALS['writes'] === 0 && str_contains($warning, 'confirm_possible_duplicates'), 'Possible duplicates require explicit confirmation');
// Redirect is deliberately stubbed; the handler catches it after the write.
renderCustomer(true,$post); check($GLOBALS['writes'] === 1 && count($GLOBALS['records']) === 2 && $GLOBALS['records'][1]['name'] === 'Ny Kund', 'Authorized new customer reaches the shared register');
echo "PASS: {$checks} invoice customer subtab checks.\n";
