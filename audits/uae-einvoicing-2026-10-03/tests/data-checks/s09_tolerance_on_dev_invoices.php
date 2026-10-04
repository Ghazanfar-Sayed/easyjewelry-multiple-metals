<?php
// Read-only. Prints aggregates only (no customer records). Run: php audits/uae-einvoicing-2026-10-03/tests/data-checks/<file>.php
// Read-only: apply PINT-AE aligned-ibrp-s-09 (S breakdown tax = round(taxable*5%,2) +/- 0.02) to dev invoices.
require 'D:/laragon/www/ej-laravel/vendor/autoload.php';
$app = require 'D:/laragon/www/ej-laravel/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$rows = DB::select("select d.invoice_id, d.subtotal, d.vat from tbl_invoice_details d join tbl_invoice i on i.id=d.invoice_id join tbl_item t on t.id=d.item_id where i.invoicetax=1 and t.taxable=1");
$g = [];
foreach ($rows as $r) {
    $k = $r->invoice_id;
    $g[$k]['net'] = bcadd($g[$k]['net'] ?? '0', number_format($r->subtotal, 2, '.', ''), 2);
    $g[$k]['vat'] = bcadd($g[$k]['vat'] ?? '0', number_format($r->vat, 2, '.', ''), 2);
    $g[$k]['n'] = ($g[$k]['n'] ?? 0) + 1;
}
$over = 0; $within = 0; $max = '0'; $overLines = [];
foreach ($g as $x) {
    $cat = bcadd(bcadd(bcmul($x['net'], '0.05', 6), '0.005', 3), '0', 2);
    $ad = ltrim(bcsub($x['vat'], $cat, 2), '-');
    if (bccomp($ad, '0.02', 2) > 0) { $over++; $overLines[] = $x['n']; } elseif (bccomp($ad, '0', 2) != 0) { $within++; }
    if (bccomp($ad, $max, 2) > 0) { $max = $ad; }
}
echo json_encode(['taxed_invoices_checked' => count($g), 'exact' => count($g) - $within - $over, 'nonzero_within_0.02' => $within, 'over_0.02' => $over, 'max_abs_diff' => $max, 'line_counts_of_failures' => $overLines]), "\n";
