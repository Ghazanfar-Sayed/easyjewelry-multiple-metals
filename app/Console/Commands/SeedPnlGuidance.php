<?php

namespace App\Console\Commands;

use App\Services\TradingProfitService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Writes the "Profit & Lose Calculation Guidance" sheet into the database as real documents, so
 * the Trading Profit & Loss report can be checked against it figure by figure:
 *
 *   SELL side   Sales Fix            100.000 g   45,000.00 gold   5,000.00 making    50,000.00
 *               Sales Unfix          125.000 g           0.00     6,000.00            6,000.00
 *               Purchase Return Fix   50.000 g   22,500.00        1,000.00           23,500.00
 *               Purchase Return Unfix 125.000 g          0.00     8,000.00            8,000.00
 *               Metal Fixing Sell    150.000 g   67,500.00            0.00           67,500.00
 *               Total Pure Fix       300.000 g  135,000.00       20,000.00          155,000.00
 *
 *   BUY side    Purchase Fix         100.000 g   40,000.00        2,500.00           42,500.00
 *               Purchase Unfix       125.000 g           0.00     3,000.00            3,000.00
 *               Sales Return Fix      50.000 g   20,000.00          500.00           20,500.00
 *               Sales Return Unfix   125.000 g           0.00     5,000.00            5,000.00
 *               Metal Fixing Buy     150.000 g   60,000.00            0.00           60,000.00
 *               Total Pure Fix       300.000 g  120,000.00       11,000.00          131,000.00
 *
 *   Gross profit 24,000.00 − expenses 4,000.00 = net profit 20,000.00
 *
 * Everything is written into one branch on one date, with "PNL-GUIDE" reference numbers, so it
 * can be filtered out — and removed again with --fresh — without touching the rest of the data.
 * The unfixed documents deliberately carry a *priced* gold value (125 g at the day's rate) that
 * the report must ignore: if the Unfix rows still read 0.00 in the gold column, the fix/unfix
 * rule is demonstrably working rather than accidentally right.
 *
 *   php artisan ej:seed-pnl-guidance [--branch=3] [--date=2026-10-18] [--fresh] [--remove]
 */
class SeedPnlGuidance extends Command
{
    protected $signature = 'ej:seed-pnl-guidance
        {--branch=3 : branch the demo documents belong to}
        {--date= : document date (d/m/Y or Y-m-d), default today}
        {--fresh : delete a previous run of this command first}
        {--remove : only delete a previous run, write nothing}
        {--wipe : empty EVERY document table first, so the guidance sheet is the only data}
        {--wipe-openings : with --wipe, also zero the party / account opening balances}';

    protected $description = 'Write the Profit & Loss guidance sheet into the database as real documents';

    private const REF = 'PNL-GUIDE';

    private const ITEM_CODE = 'PNLGUIDE999';

    /**
     * The tables --wipe empties, so that the guidance sheet is the only data left to read a
     * report from. Master data — branches, parties, items, accounts, currencies, locations,
     * fields, users, roles, salesmen, config — is never in this list, and neither are the
     * party / account opening balances (those are columns on the master rows; --wipe-openings
     * zeroes them separately).
     *
     * @var array<string, list<string>> heading shown in the output => its tables
     */
    private const DOCUMENT_TABLES = [
        'Sales and purchase documents' => [
            'tbl_invoice', 'tbl_invoice_details',
            'tbl_bill', 'tbl_bill_details',
            'tbl_sales_return', 'tbl_sales_return_details',
            'tbl_purchase_return', 'tbl_purchase_return_details',
            'tbl_exchange_metal', 'tbl_exchange_metal_details',
            'tbl_opening', 'tbl_opening_details',
            'tbl_order', 'tbl_layaway',
        ],
        'Money and metal movements' => [
            'tbl_fix_metal', 'tbl_sold_metal_fixing',
            'tbl_expense', 'tbl_expense_main',
            'tbl_journal',
            'tbl_transaction_currency',
            'tbl_transaction_metal', 'tbl_transaction_metal_main',
            'tbl_bank_transfer', 'tbl_transfer_metal',
            'tbl_position', 'tbl_closed_position',
            'tbl_loan', 'tbl_loan_repayment',
            'tbl_scheme', 'tbl_scheme_details',
        ],
        'Stock and inventory history' => [
            'tbl_item_barcode', 'tbl_item_nonbarcode',
            'tbl_metal_stocktaking', 'tbl_availabilitychange',
            'tbl_location_change', 'tbl_location_check',
        ],
    ];

    /** The audit trails of the documents above (App\Services\AuditTrail::SOURCES). */
    private const AUDIT_TABLES = [
        'tbl_invoice_audit', 'tbl_bill_audit', 'tbl_sales_return_audit', 'tbl_purchase_return_audit',
        'tbl_exchange_metal_audit', 'tbl_fix_metal_audit', 'tbl_transaction_metal_audit',
        'tbl_transaction_currency_audit', 'tbl_bank_transfer_audit', 'tbl_transfer_metal_audit',
        'tbl_location_change_audit', 'tbl_cheque_audit', 'tbl_journal_audit', 'tbl_opening_audit',
        'tbl_party_opening_audit', 'tbl_account_opening_audit', 'tbl_item_audit',
    ];

    /** Pure-gram prices of the sheet: everything sold at 450, everything bought at 400. */
    private const SELL_RATE = 450.0;

    private const BUY_RATE = 400.0;

    public function handle(): int
    {
        $branch = (int) $this->option('branch');
        $date = todbdate($this->option('date'), date('Y-m-d'));
        $userId = (int) (DB::table('tbl_user')->where('role', 1)->min('userid') ?? 1);

        if ($this->option('wipe')) {
            $this->wipe();
        }

        if ($this->option('remove') || $this->option('fresh')) {
            $removed = $this->remove($branch);
            $this->info("Removed {$removed} document(s) of an earlier run.");

            if ($this->option('remove')) {
                return self::SUCCESS;
            }
        }

        if (! DB::table('tbl_branch')->where('id', $branch)->exists()) {
            $this->error("Branch {$branch} does not exist.");

            return self::FAILURE;
        }

        DB::transaction(function () use ($branch, $date, $userId) {
            $itemId = $this->item();
            [$customer, $supplier] = $this->parties($branch);
            [$expenseAccount, $bankAccount] = $this->accounts($branch);

            // ---------------- sell side ----------------
            $this->invoice($branch, $date, $userId, $itemId, $customer, 2, 'S1', 100, 5000, 'Sales — Fix');
            $this->invoice($branch, $date, $userId, $itemId, $customer, 1, 'S2', 125, 6000, 'Sales — Unfix');
            $this->purchaseReturn($branch, $date, $userId, $itemId, $supplier, 2, 'S3', 50, 1000, 'Purchase Return — Fix');
            $this->purchaseReturn($branch, $date, $userId, $itemId, $supplier, 1, 'S4', 125, 8000, 'Purchase Return — Unfix');
            $this->fixing($branch, $date, $userId, $customer, 1, 'S5', 150, 67500, 'Metal Fixing — Sell Position');

            // ---------------- buy side -----------------
            $this->bill($branch, $date, $userId, $itemId, $supplier, 2, 'B1', 100, 2500, 'Purchase — Fix');
            $this->bill($branch, $date, $userId, $itemId, $supplier, 1, 'B2', 125, 3000, 'Purchase — Unfix');
            $this->salesReturn($branch, $date, $userId, $itemId, $customer, 2, 'B3', 50, 500, 'Sales Return — Fix');
            $this->salesReturn($branch, $date, $userId, $itemId, $customer, 1, 'B4', 125, 5000, 'Sales Return — Unfix');
            $this->fixing($branch, $date, $userId, $supplier, 0, 'B5', 150, 60000, 'Metal Fixing — Buy Position');

            // ---------------- expenses -----------------
            $this->expense($branch, $date, $userId, $expenseAccount, $bankAccount, 4000, 'Shop rent, salaries and utilities');
        });

        $this->newLine();
        $this->info('Seeded the guidance sheet into branch '.$branch.' on '.$date.'.');
        $this->newLine();

        $this->report($date, $branch);

        return self::SUCCESS;
    }

    /** Prints the seeded period back through the report service, next to the guidance figures. */
    private function report(string $date, int $branch): void
    {
        $s = app(TradingProfitService::class)->summary($date, $date, $branch);

        $money = fn (float $v): string => number_format($v, 2);
        $gram = fn (float $v): string => number_format($v, 3);

        foreach (['sell' => 'SELL SIDE (metal out)', 'buy' => 'BUY SIDE (metal in)'] as $side => $heading) {
            $this->line("<options=bold>{$heading}</>");
            $rows = [];
            foreach ($s[$side]['rows'] as $row) {
                $rows[] = [
                    $row['label'],
                    $row['type'],
                    $row['pure_counted'] ? $gram($row['pure']) : '('.$gram($row['pure']).')',
                    $money($row['gold']),
                    $money($row['making']),
                    $money($row['total']),
                ];
            }
            $t = $s[$side]['totals'];
            $rows[] = ['Total Pure Fix', '', $gram($t['pure']), $money($t['gold']), $money($t['making']), $money($t['total'])];
            $this->table(['Transaction', 'Type', 'Pure Amount', 'Gold Price', 'Making', 'Total'], $rows);
        }

        $this->table(['', 'Report', 'Guidance'], [
            ['Sales summary (pure)', $gram($s['sell']['totals']['pure']), '300.000'],
            ['Sales summary (total)', $money($s['sell']['totals']['total']), '155,000.00'],
            ['Purchase summary (pure)', $gram($s['buy']['totals']['pure']), '300.000'],
            ['Purchase summary (total)', $money($s['buy']['totals']['total']), '131,000.00'],
            ['Gross profit', $money($s['gross_profit']), '24,000.00'],
            ['Expenses', $money($s['expenses']), '4,000.00'],
            // the sheet has no exchange and no revaluation, so these two stay 0.00 unless the
            // branch really holds one on this date — in which case the net profit moves with it
            ['Metal exchange gain & loss', $money($s['metal_exchange']['making']), '0.00'],
            ['Revaluation gain & loss', $money($s['revaluation']['making']), '0.00'],
            ['Net profit', $money($s['net_profit']), '20,000.00'],
        ]);

        $this->line('  metal margin  '.$money($s['metal_margin']).'   making margin  '.$money($s['making_margin']));
        $this->line($s['position']['balanced']
            ? '  <info>Position balanced: '.$gram($s['position']['sell_pure']).' g fixed out = '.$gram($s['position']['buy_pure']).' g fixed in.</info>'
            : '  <comment>Open position: '.$gram($s['position']['difference']).' g — part of the gross profit is unrealised.</comment>');
    }

    // ------------------------------------------------------------------ master data

    /** A 999 non-barcoded item (purity 1, so gross weight = pure weight and the sheet reads straight). */
    private function item(): int
    {
        $id = DB::table('tbl_item')->where('item_code', self::ITEM_CODE)->value('id');

        return (int) ($id ?? DB::table('tbl_item')->insertGetId([
            'karat' => '999',
            'item_code' => self::ITEM_CODE,
            'description' => 'P&L guidance 999 gold',
            'standard_purity' => 1,
            'actual_purity' => 1,
            'barcodeable' => 0,
            'taxable' => 0,
            'category_id' => null,
        ]));
    }

    /** @return array{0:int,1:int} customer and supplier of the branch */
    private function parties(int $branch): array
    {
        $parties = DB::table('tbl_party')->where('branch', $branch)->orderBy('id')->pluck('id')->all();

        if (count($parties) < 2) {
            throw new \RuntimeException("Branch {$branch} needs at least two parties.");
        }

        return [(int) $parties[0], (int) $parties[1]];
    }

    /** @return array{0:int,1:int} expense account and bank account of the branch */
    private function accounts(int $branch): array
    {
        return [
            $this->account('P&L Guidance Expenses', 2, $branch),
            $this->account('P&L Guidance Bank', 1, $branch),
        ];
    }

    private function account(string $name, int $type, int $branch): int
    {
        $id = DB::table('tbl_account')->where('name', $name)->where('branch', $branch)->value('id');

        return (int) ($id ?? DB::table('tbl_account')->insertGetId([
            'name' => $name,
            'type' => $type,
            'parentcategory' => 0,
            'description' => 'Created by ej:seed-pnl-guidance',
            'currency' => 1,
            'branch' => $branch,
            'opening_edit_date' => '1970-01-01',
            'opening_editor' => 0,
            'currency_opening_balance' => 0,
        ]));
    }

    // ------------------------------------------------------------------ documents

    /**
     * The money of one document line. A Fix document is priced at the side's rate; an Unfix one
     * is priced too (the metal is still valued on paper) but only its making is ever earned.
     *
     * @return array{gold: float, making: float, subtotal: float}
     */
    private function money(float $pure, float $making, float $rate): array
    {
        $gold = $pure * $rate;

        return ['gold' => $gold, 'making' => $making, 'subtotal' => $gold + $making];
    }

    private function invoice(int $branch, string $date, int $userId, int $itemId, int $party, int $type, string $ref, float $pure, float $making, string $memo): void
    {
        $m = $this->money($pure, $making, self::SELL_RATE);
        $id = $this->nextId('tbl_invoice');

        DB::table('tbl_invoice')->insert([
            'id' => $id,
            'invoicetype' => $type,
            'invoicehedgetype' => 2,   // W/O Hedge: no extra tbl_fix_metal row
            'invoicetax' => 2,         // no VAT, the sheet is VAT free
            'invoicerefnumber' => self::REF.'-'.$ref,
            'memo' => $memo,
            'invoiceterm' => 0,
            'metalozrate' => $this->ozRate(self::SELL_RATE),
            'metalgrate' => self::SELL_RATE,
            'metalexchangerate' => $this->usdAed(),
            'date' => $date,
            'party' => $party,
            'currency' => 1,
            'exchangerate' => 1,
            'totalquantity' => 1,
            'totalgweight' => $pure,
            'totalpweight' => $pure,
            'subtotalmaking' => $m['making'],
            'totalmaking' => $m['making'],
            'subtotal' => $m['subtotal'],
            'vat' => 0,
            'roundoff' => 0,
            'total' => $m['subtotal'],
            'credit' => 0,
            'terms' => 0,
            'salesman' => 0,
            'paid' => 0,
            'creator' => $userId,
            'branch' => $branch,
            'created_at' => $date.' 12:00:00',
        ]);

        DB::table('tbl_invoice_details')->insert($this->detailLine(['invoice_id' => $id, 'item_details_id' => 0], $itemId, $pure, $m, $branch, $memo));

        $this->stock($itemId, $branch, -$pure, $making);
    }

    private function bill(int $branch, string $date, int $userId, int $itemId, int $party, int $type, string $ref, float $pure, float $making, string $memo): void
    {
        $m = $this->money($pure, $making, self::BUY_RATE);
        $id = $this->nextId('tbl_bill');

        DB::table('tbl_bill')->insert([
            'id' => $id,
            'billtype' => $type,
            'billhedgetype' => 2,
            'billtax' => 2,
            'billrefnumber' => self::REF.'-'.$ref,
            'metalozrate' => $this->ozRate(self::BUY_RATE),
            'metalgrate' => (int) self::BUY_RATE,
            'metalexchangerate' => $this->usdAed(),
            'date' => $date,
            'party' => $party,
            'currency' => 1,
            'exchangerate' => 1,
            'totalquantity' => 1,
            'totalgweight' => $pure,
            'totalpweight' => $pure,
            'subtotalmaking' => $m['making'],
            'totalmaking' => $m['making'],
            'subtotal' => $m['subtotal'],
            'vat' => 0,
            'roundoff' => 0,
            'total' => $m['subtotal'],
            'purchaser' => $userId,
            'creator' => $userId,
            'branch' => $branch,
            'created_at' => $date.' 12:00:00',
        ]);

        DB::table('tbl_bill_details')->insert($this->detailLine(['bill_id' => $id], $itemId, $pure, $m, $branch, $memo));

        $this->stock($itemId, $branch, $pure, $making);
    }

    private function salesReturn(int $branch, string $date, int $userId, int $itemId, int $party, int $type, string $ref, float $pure, float $making, string $memo): void
    {
        $m = $this->money($pure, $making, self::BUY_RATE);

        $id = DB::table('tbl_sales_return')->insertGetId([
            'salesreturntype' => $type,
            'salesreturntax' => 2,
            'salesreturnrefnumber' => self::REF.'-'.$ref,
            'metalozrate' => $this->ozRate(self::BUY_RATE),
            'metalgrate' => (int) self::BUY_RATE,
            'metalexchangerate' => $this->usdAed(),
            'date' => $date,
            'party' => $party,
            'currency' => 1,
            'exchangerate' => 1,
            'totalquantity' => 1,
            'totalgweight' => $pure,
            'totalpweight' => $pure,
            'subtotalmaking' => $m['making'],
            'totalmaking' => $m['making'],
            'subtotal' => $m['subtotal'],
            'vat' => 0,
            'roundoff' => 0,
            'total' => $m['subtotal'],
            'creator' => $userId,
            'branch' => $branch,
            'created_at' => $date.' 12:00:00',
        ]);

        DB::table('tbl_sales_return_details')->insert($this->detailLine(['salesreturn_id' => $id], $itemId, $pure, $m, $branch, $memo));

        $this->stock($itemId, $branch, $pure, $making);
    }

    private function purchaseReturn(int $branch, string $date, int $userId, int $itemId, int $party, int $type, string $ref, float $pure, float $making, string $memo): void
    {
        $m = $this->money($pure, $making, self::SELL_RATE);

        $id = DB::table('tbl_purchase_return')->insertGetId([
            'purchasereturntype' => $type,
            'purchasereturntax' => 2,
            'purchasereturnrefnumber' => self::REF.'-'.$ref,
            'metalozrate' => $this->ozRate(self::SELL_RATE),
            'metalgrate' => self::SELL_RATE,
            'metalexchangerate' => $this->usdAed(),
            'date' => $date,
            'party' => $party,
            'currency' => 1,
            'exchangerate' => 1,
            'totalquantity' => 1,
            'totalgweight' => $pure,
            'totalpweight' => $pure,
            'subtotalmaking' => $m['making'],
            'totalmaking' => $m['making'],
            'subtotal' => $m['subtotal'],
            'vat' => 0,
            'roundoff' => 0,
            'total' => $m['subtotal'],
            'terms' => 0,
            'paid' => 0,
            'creator' => $userId,
            'branch' => $branch,
            'created_at' => $date.' 12:00:00',
        ]);

        DB::table('tbl_purchase_return_details')->insert($this->detailLine(['purchasereturn_id' => $id, 'item_details_id' => 0], $itemId, $pure, $m, $branch, $memo));

        $this->stock($itemId, $branch, -$pure, $making);
    }

    /** type 1 = Sell (Metal to Currency), 0 = Buy (Currency to Metal). */
    private function fixing(int $branch, string $date, int $userId, int $party, int $type, string $ref, float $pure, float $amount, string $memo): void
    {
        DB::table('tbl_fix_metal')->insert([
            'fixingrefnumber' => self::REF.'-'.$ref,
            'type' => $type,
            'metalozrate' => $this->ozRate($amount / $pure),
            'metalgrate' => $amount / $pure,
            'metalexchangerate' => $this->usdAed(),
            'date' => $date,
            'party' => $party,
            'currency' => 1,
            'exchangerate' => 1,
            'memo' => $memo,
            'pweight' => $pure,
            'amount' => $amount,
            'invoice_id' => 0,
            'bill_id' => 0,
            'branch' => $branch,
            'creator' => $userId,
            'created_at' => $date.' 12:00:00',
        ]);
    }

    private function expense(int $branch, string $date, int $userId, int $expenseAccount, int $bankAccount, float $amount, string $memo): void
    {
        $id = DB::table('tbl_expense_main')->insertGetId([
            'taxtype' => 2,
            'date' => $date,
            'expense_account' => $expenseAccount,
            'party' => 0,
            'currency' => 1,
            'exchangerate' => 1,
            'memo' => self::REF.' — '.$memo,
            'subtotal' => $amount,
            'vat' => 0,
            'total' => $amount,
            'closeschemedetailsidpaid' => 0,
            'creator' => $userId,
            'created_at' => $date.' 12:00:00',
            'editor' => 0,
            'edited_at' => $date.' 12:00:00',
            'branch' => $branch,
        ]);

        // enterexpense.php names these two columns the opposite way round to what they hold:
        // `expense_account` is the bank the cheque is drawn on and `bank_account` is the expense
        // account being charged. Written the way the page writes them, so the reports agree.
        DB::table('tbl_expense')->insert([
            'expense_id' => $id,
            'taxtype' => 2,
            'date' => $date,
            'expense_account' => $bankAccount,
            'party' => 0,
            'currency' => 1,
            'exchangerate' => 1,
            'bank_account' => $expenseAccount,
            'memo' => self::REF.' — '.$memo,
            'subtotal' => $amount,
            'vat' => 0,
            'total' => $amount,
            'closeschemedetailsidpaid' => 0,
        ]);
    }

    /** The single detail line every demo document carries. */
    private function detailLine(array $owner, int $itemId, float $pure, array $m, int $branch, string $memo): array
    {
        return $owner + [
            'item_id' => $itemId,
            'description' => $memo,
            'purity' => 1,
            'quantity' => 1,
            'gweight' => $pure,
            'pweight' => $pure,
            'unitmaking' => $pure > 0 ? $m['making'] / $pure : 0,
            'totalmaking' => $m['making'],
            'subtotal' => $m['subtotal'],
            'vat' => 0,
            'total' => $m['subtotal'],
            'branch' => $branch,
        ];
    }

    /**
     * Keeps tbl_item_nonbarcode in step so stock reports stay consistent with the documents.
     *
     * $making is the line's making AMOUNT (not a rate); the sign of $pure is the direction. A
     * stock IN blends the arriving rate into what is on hand, a stock OUT leaves the rate alone
     * because stock leaves at the prevailing rate — see nonbarcode_blend_rate().
     */
    private function stock(int $itemId, int $branch, float $pure, float $making = 0.0): void
    {
        $exists = DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $branch)->exists();
        $rate = $pure == 0.0 ? 0.0 : abs($making / $pure);

        if ($exists) {
            if ($pure > 0) {
                nonbarcode_blend_rate($itemId, $branch, $pure, $rate);
            }

            DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $branch)->update([
                'rem_qty' => DB::raw('rem_qty + '.($pure > 0 ? 1 : -1)),
                'rem_gweight' => DB::raw('rem_gweight + '.$pure),
                'rem_pweight' => DB::raw('rem_pweight + '.$pure),
            ]);

            return;
        }

        DB::table('tbl_item_nonbarcode')->insert([
            'item_id' => $itemId,
            'rem_qty' => $pure > 0 ? 1 : -1,
            'rem_gweight' => $pure,
            'rem_pweight' => $pure,
            'unitmaking' => $pure > 0 ? $rate : fetchnonbarcodemakingrate($itemId, $branch),
            'branch' => $branch,
        ]);
    }

    /**
     * tbl_invoice / tbl_bill have no AUTO_INCREMENT (the legacy app numbers them per branch in
     * tbl_invoice_number): take the next free id and move that branch's counter past it.
     */
    private function nextId(string $table): int
    {
        $id = ((int) DB::table($table)->max('id')) + 1;
        $counter = $table === 'tbl_invoice' ? 'tbl_invoice_number' : 'tbl_bill_number';
        $column = 'branch_'.$this->option('branch');

        if (DB::getSchemaBuilder()->hasColumn($counter, $column)) {
            DB::table($counter)->where('id', 1)->where($column, '<=', $id)->update([$column => $id + 1]);
        }

        return $id;
    }

    /**
     * The ounce rate a document must store for its lines to be worth $perPureGram per gram.
     *
     * Every page works a line's metal value out as `pweight / grams_per_ounce_rate * metalozrate`,
     * and `cfg('grams_per_ounce_rate')` is NOT 31.1035: SiteConfig multiplies the stored value by
     * 0.27218291 (= 1 / $usd_aed_rate), so the USD → AED conversion is already inside that divisor.
     * Multiplying by the same figure is therefore the exact inverse of what the pages do, and the
     * result matches fetchgoldrate() (which spells the same conversion out as `* 31.1035 / 3.674`).
     *
     * Dividing by $usd_aed_rate here as well — the obvious-looking way to write it — stored a rate
     * 3.674x too small, which made every form restate the seeded making when the document was
     * reopened.
     */
    private function ozRate(float $perPureGram): float
    {
        return $perPureGram * (float) cfg('grams_per_ounce_rate');
    }

    private function usdAed(): float
    {
        return (float) cfg('usd_aed_rate') ?: 3.674;
    }

    /**
     * Empties the document tables listed above, so the only transactions left anywhere in the
     * database are the ones this command writes. Master data stays, and the per-branch invoice
     * and bill counters go back to 1 so the next document entered starts from a clean number.
     *
     * Every table is emptied with a plain delete inside one transaction: if anything goes wrong
     * the database is left exactly as it was.
     */
    private function wipe(): void
    {
        $groups = self::DOCUMENT_TABLES + ['Audit trails' => self::AUDIT_TABLES];
        $cleared = [];

        DB::transaction(function () use ($groups, &$cleared) {
            foreach ($groups as $heading => $tables) {
                foreach ($tables as $table) {
                    if (! DB::getSchemaBuilder()->hasTable($table)) {
                        $this->warn("  skipped {$table} (no such table)");

                        continue;
                    }

                    $rows = DB::table($table)->delete();

                    if ($rows > 0) {
                        $cleared[$heading][$table] = $rows;
                    }
                }
            }

            foreach (['tbl_invoice_number', 'tbl_bill_number'] as $counter) {
                DB::table($counter)->update(['branch_1' => 1, 'branch_2' => 1, 'branch_3' => 1, 'branch_4' => 1]);
            }

            if ($this->option('wipe-openings')) {
                DB::table('tbl_party')->update(['metal_opening_balance' => 0, 'currency_opening_balance' => 0]);
                DB::table('tbl_account')->update(['currency_opening_balance' => 0]);
            }
        });

        $total = 0;
        foreach ($cleared as $heading => $tables) {
            $this->line('<options=bold>'.$heading.'</>');
            foreach ($tables as $table => $rows) {
                $this->line(sprintf('  %-34s %d', $table, $rows));
                $total += $rows;
            }
        }

        if ($this->option('wipe-openings')) {
            $this->line('  party and account opening balances zeroed');
        }

        $this->info("Wiped {$total} row(s); master data (branches, parties, items, accounts, users, config) kept.");
        $this->newLine();
    }

    /** Deletes everything an earlier run of this command wrote into the branch. */
    private function remove(int $branch): int
    {
        $like = self::REF.'-%';
        $count = 0;

        foreach ([
            ['tbl_invoice', 'invoicerefnumber', 'tbl_invoice_details', 'invoice_id'],
            ['tbl_bill', 'billrefnumber', 'tbl_bill_details', 'bill_id'],
            ['tbl_sales_return', 'salesreturnrefnumber', 'tbl_sales_return_details', 'salesreturn_id'],
            ['tbl_purchase_return', 'purchasereturnrefnumber', 'tbl_purchase_return_details', 'purchasereturn_id'],
        ] as [$table, $refColumn, $detailTable, $foreignKey]) {
            $ids = DB::table($table)->where('branch', $branch)->where($refColumn, 'like', $like)->pluck('id')->all();
            if ($ids !== []) {
                DB::table($detailTable)->whereIn($foreignKey, $ids)->delete();
                $count += DB::table($table)->whereIn('id', $ids)->delete();
            }
        }

        $count += DB::table('tbl_fix_metal')->where('branch', $branch)->where('fixingrefnumber', 'like', $like)->delete();

        $expenses = DB::table('tbl_expense_main')->where('branch', $branch)->where('memo', 'like', self::REF.'%')->pluck('id')->all();
        if ($expenses !== []) {
            DB::table('tbl_expense')->whereIn('expense_id', $expenses)->delete();
            $count += DB::table('tbl_expense_main')->whereIn('id', $expenses)->delete();
        }

        $itemId = DB::table('tbl_item')->where('item_code', self::ITEM_CODE)->value('id');
        if ($itemId) {
            DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $branch)->delete();
        }

        return $count;
    }
}
