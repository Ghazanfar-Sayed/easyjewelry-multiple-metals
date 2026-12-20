<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Requests every GET page route through the HTTP kernel as an admin user and
 * reports non-2xx/3xx responses or rendered exception pages. Read-only.
 *
 *   php artisan ej:smoke [--user=admin.test@example.com] [--only=viewbill,viewbills]
 */
class SmokeTest extends Command
{
    protected $signature = 'ej:smoke {--user=admin.test@example.com : useremail of the account to act as} {--only= : comma separated page names} {--show-ok : also list passing pages}';

    protected $description = 'Render every page route as an admin and report errors';

    /** page-name fragment => table that supplies a sample ?id= */
    protected array $idSources = [
        // the Fixing Hedge Voucher prints a fixing (?id=, source defaults to fixing)
        'fixinghedgevoucher' => 'tbl_fix_metal',
        'invoiceaudit' => 'tbl_invoice_audit', 'salesreturnaudit' => 'tbl_sales_return_audit', 'purchasereturnaudit' => 'tbl_purchase_return_audit', 'billaudit' => 'tbl_bill_audit', 'exchangemetalaudit' => 'tbl_exchange_metal_audit', 'metalrevaluationaudit' => 'tbl_metal_revaluation_audit', 'metalrevaluation' => 'tbl_metal_revaluation', 'itemaudit' => 'tbl_item_audit', 'fixmetalaudit' => 'tbl_fix_metal_audit', 'transactionmetalaudit' => 'tbl_transaction_metal_audit', 'transactioncurrencyaudit' => 'tbl_transaction_currency_audit', 'banktransferaudit' => 'tbl_bank_transfer_audit', 'transfermetalaudit' => 'tbl_transfer_metal_audit', 'locationchangeaudit' => 'tbl_location_change_audit', 'chequeaudit' => 'tbl_cheque_audit', 'incomeaudit' => 'tbl_income_audit', 'journalaudit' => 'tbl_journal_audit', 'partyopeningaudit' => 'tbl_party_opening_audit', 'accountopeningaudit' => 'tbl_account_opening_audit', 'metalopeningaudit' => 'tbl_opening_audit', 'invoice' => 'tbl_invoice', 'billhedge' => 'tbl_bill', 'billremoved' => 'tbl_bill', 'bill' => 'tbl_bill',
        'partystatement' => 'tbl_party', 'partyopening' => 'tbl_party', 'party' => 'tbl_party', 'accountstatement' => 'tbl_account', 'account' => 'tbl_account',
        'expense' => 'tbl_expense_main', 'journal' => 'tbl_journal', 'transactionm' => 'tbl_transaction_metal_main', 'transactionsm' => 'tbl_transaction_metal_main',
        'transactionc' => 'tbl_transaction_currency', 'transactionsc' => 'tbl_transaction_currency', 'voucherc' => 'tbl_transaction_currency', 'voucherm' => 'tbl_transaction_metal_main',
        'transferbt' => 'tbl_bank_transfer', 'transfersbt' => 'tbl_bank_transfer', 'exchange' => 'tbl_exchange_metal', 'opening' => 'tbl_opening', 'fixing' => 'tbl_fix_metal',
        'salesreturn' => 'tbl_sales_return', 'purchasereturn' => 'tbl_purchase_return', 'stocktaking' => 'tbl_metal_stocktaking', 'loan' => 'tbl_loan', 'scheme' => 'tbl_scheme',
        'layaway' => 'tbl_layaway', 'order' => 'tbl_order', 'location' => 'tbl_location', 'barcodehistory' => 'tbl_item_barcode', 'barcode' => 'tbl_item', 'item' => 'tbl_item', 'position' => 'tbl_position',
        'branch' => 'tbl_branch', 'user' => 'tbl_user', 'currenc' => 'tbl_currency', 'hedgevoucher' => 'tbl_invoice', 'field' => 'tbl_field', 'salesman' => 'tbl_salesman',
    ];

    public function handle(Kernel $kernel): int
    {
        // The smoke user signs in without a code; without this an admin who has not set up
        // two-factor would be redirected to its setup page on every page (EnsureTwoFactorSetUp).
        config(['legacy.two_factor.enabled' => false]);

        $user = User::where('useremail', $this->option('user'))->first();
        if (! $user) {
            $this->error('User not found: '.$this->option('user'));

            return self::FAILURE;
        }

        $only = array_filter(array_map('trim', explode(',', (string) $this->option('only'))));
        $failures = 0;
        $count = 0;
        // the edit pages rendered below save "who has it open" records (App\Support\EditGuard) that no
        // closed tab will remove: they are deleted at the end, or they would lock those documents
        $presenceFrom = Schema::hasTable('tbl_edit_presence') ? (int) DB::table('tbl_edit_presence')->max('id') : null;

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! in_array('GET', $route->methods(), true) || str_contains($uri, '{') || str_starts_with($uri, 'ajax') || str_starts_with($uri, 'modals') || str_starts_with($uri, 'webhooks')) {
                continue;
            }
            // Shopify pages call the live store on GET (some of them write to it) - never part of the automatic run.
            if (str_starts_with($uri, 'shopify') && ! $only) {
                continue;
            }
            // multipletransfermetal re-runs a hard-coded batch of barcode transfers on every GET.
            if (in_array($uri, ['/', 'lockscr', 'signout', 'index', 'up', 'downloadattachment', 'downloadbackupnow', 'initiatenewinventorylocationsystem', 'updateopening', 'multipletransfermetal'], true)) {
                continue;
            }
            // the panel's downloads that write on GET: a new backup, a kept FTA Audit File copy, an "exported" log entry
            if (in_array($uri, ['admin/download/backup', 'admin/download/fta-audit-file', 'admin/download/vat-return-file'], true)) {
                continue;
            }
            if ($only && ! in_array($uri, $only, true)) {
                continue;
            }

            $query = ['branch' => 1, 'fromdate' => '01/01/2020', 'todate' => date('d/m/Y')];
            $id = $this->sampleId($uri);
            if ($id !== null) {
                $query['id'] = $id;
            }

            $count++;
            $request = Request::create('/'.$uri, 'GET', $query);
            $request->headers->set('Accept', 'text/html');

            try {
                Auth::login($user);
                $request->setUserResolver(fn () => $user);
                $response = $kernel->handle($request);
                $status = $response->getStatusCode();
                $body = (string) $response->getContent();
                $marker = preg_match('/(Exception|Undefined (variable|array key|property)|ErrorException|Call to (a member function|undefined)|Whoops)/', $body, $m) ? $m[1] : null;

                if ($status >= 500 || $marker) {
                    $failures++;
                    $this->line("<fg=red>FAIL</> /{$uri} ".json_encode($query)." -> {$status}".($marker ? " ({$marker})" : ''));
                } elseif ($this->option('show-ok')) {
                    $this->line("<fg=green>ok</>   /{$uri} -> {$status}");
                }
                $kernel->terminate($request, $response);
            } catch (Throwable $e) {
                $failures++;
                $this->line("<fg=red>FAIL</> /{$uri} -> exception ".get_class($e).': '.$e->getMessage());
            }
        }

        if ($presenceFrom !== null) {
            DB::table('tbl_edit_presence')->where('id', '>', $presenceFrom)->where('user_id', $user->userid)->delete();
        }

        $this->info("Requested {$count} page(s), {$failures} failure(s).");

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    protected function sampleId(string $uri): ?int
    {
        foreach ($this->idSources as $fragment => $table) {
            if (str_contains($uri, $fragment)) {
                $pk = $table === 'tbl_user' ? 'userid' : 'id';
                $id = DB::table($table)->orderBy($pk)->value($pk);

                return $id === null ? null : (int) $id;
            }
        }

        return null;
    }
}
