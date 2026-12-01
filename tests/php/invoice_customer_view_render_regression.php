<?php
declare(strict_types=1);
session_start();
function save_data(string $file, mixed $data): bool { return true; }
require __DIR__ . '/invoice_assistance_render_regression.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$checks = 0;
$assertSub = static function(bool $ok, string $message) use (&$checks): void { $checks++; if (!$ok) throw new RuntimeException($message); };
foreach ([false,true] as $pwa) {
    $html = render_invoice(false, $pwa, ['invoice_view'=>'customers','edit_id'=>'invoice123']);
    $assertSub(str_contains($html, 'name="action" value="save_customer"') && str_contains($html, 'data-form-dictation'), 'Authorized invoice view includes customer form and voice in portal and PWA');
    $assertSub(str_contains($html, 'data-invoice-customer-card') && !str_contains($html, 'name="action" value="delete_customer"'), 'Selector retained, delete action excluded');
    $assertSub(!str_contains($html, 'name="id" value="invoice123"'), 'Invoice edit id cannot become a customer edit id');
}
$article = render_invoice(false,true,['invoice_view'=>'articles']);
$assertSub(str_contains($article,'data-form-dictation') && str_contains($article,'data-kind="price"'), 'Article editor offers voice price');
echo "PASS: {$checks} invoice subtab render checks.\n";
