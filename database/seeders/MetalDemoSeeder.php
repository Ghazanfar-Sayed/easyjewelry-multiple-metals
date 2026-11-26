<?php

namespace Database\Seeders;

use App\Filament\Pages\TransferMetal;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Resources\FixMetals\Schemas\FixMetalForm;
use App\Filament\Resources\Invoices\Support\InvoiceSaver;
use App\Filament\Resources\Openings\Schemas\OpeningForm;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnWriter;
use App\Filament\Resources\PurchaseReturns\Schemas\PurchaseReturnForm;
use App\Filament\Resources\SalesReturns\SalesReturnWriter;
use App\Filament\Resources\SalesReturns\Schemas\SalesReturnForm;
use App\Filament\Resources\TransactionCurrencies\Actions\TransactionCurrencyActions;
use App\Filament\Resources\TransactionMetals\Actions\TransactionMetalActions;
use App\Filament\Support\BillMath;
use App\Filament\Support\ExchangeMath;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\TransactionMath;
use App\Models\FixMetal;
use App\Models\MetalType;
use App\Models\Party;
use App\Models\User;
use App\Services\MetalRates;
use App\Services\MetalRevaluationWriter;
use App\Services\PartyBalanceService;
use App\Support\Metal;
use App\Support\MetalTransactionKind;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Sample data for the per-metal reports (Gold, Silver, Platinum) and Party Balances — a demo of
 * a jeweller's last three months, NOT part of DatabaseSeeder.
 *
 *   php artisan db:seed --class=MetalDemoSeeder                         (re)create the demo data
 *   METAL_DEMO_REMOVE=1 php artisan db:seed --class=MetalDemoSeeder     only remove it
 *   php artisan tinker --execute="Database\Seeders\MetalDemoSeeder::remove()"   the same, from tinker
 *
 * Every document is written through the save path the app's own entry pages use
 * (InvoiceSaver, BillWriter, SalesReturnWriter, PurchaseReturnWriter, TransactionCurrencyActions,
 * TransactionMetalActions, the Fix Metal / Open Metal / Exchange Metal create pages' writes,
 * TransferMetal::transfer(), MetalRevaluationWriter, the Party Opening action), after the same
 * server-side recompute (InvoiceMath, BillWriter::normalize(), the return writers' recompute), so
 * balances, the fixing per metal of a mixed hedged bill, stock and audit rows are what real entry
 * produces.
 *
 * Markers — remove() deletes only these, and the documents hanging off them:
 *   parties   party_name "DEMO …"           items      item_code "DEMO-…"
 *   accounts  name "DEMO …"                 exchanges  memo "DEMO …"
 *   revaluations reference "DEMO-…"         openings / transfers: lines of a DEMO- item
 *   invoices, bills, returns, fixings, receipts / payments, metal vouchers: party is a DEMO party
 * Running the seeder again first removes an earlier run, so it always ends with one copy.
 *
 * Settings it leaves behind (never undone by remove()): Silver 3.50 and Platinum 115.00 AED per
 * pure gram when they were 0, the gold karat rates when 22K was 0, and branch 1 trading
 * Gold + Silver + Platinum, branch 2 Gold + Silver.
 */
class MetalDemoSeeder extends Seeder
{
    public const SILVER = 61;

    public const PLATINUM = 62;

    private int $user;

    private string $today;

    /** item code => tbl_item.id of the items used */
    private array $items = [];

    /** short key => tbl_party.id */
    private array $parties = [];

    /** branch => [cash account, bank account] */
    private array $accounts = [];

    /** tbl_item_barcode ids already put on a demo document */
    private array $usedBarcodes = [];

    private array $created = [];

    public function run(): void
    {
        if (app()->environment('production') && ! env('METAL_DEMO_FORCE')) {
            throw new RuntimeException('MetalDemoSeeder refuses to run in production (set METAL_DEMO_FORCE=1 to insist).');
        }

        $this->command?->info('Database: '.DB::connection()->getDatabaseName());

        $admin = User::where('role', 1)->orderBy('userid')->first() ?? throw new RuntimeException('No admin user (role 1).');
        Auth::setUser($admin);
        $this->user = (int) $admin->userid;
        $this->today = date('Y-m-d');

        $removed = self::remove();
        if (array_sum($removed) > 0) {
            $this->command?->info('Removed an earlier demo run: '.json_encode(array_filter($removed)));
        }
        if (env('METAL_DEMO_REMOVE')) {
            return;
        }

        $this->settings();
        $this->items();
        $this->accounts();
        $this->parties();

        DB::transaction(function () {
            $this->documents();
        });

        $this->command?->info('Created: '.json_encode($this->created));
    }

    // ------------------------------------------------------------------ settings & master data

    private function settings(): void
    {
        // Silver / Platinum rates per pure gram, as Metal Types > Edit saves them (MetalTypeForm::stamp())
        foreach ([self::SILVER => 3.50, self::PLATINUM => 115.00] as $id => $rate) {
            $type = MetalType::find($id) ?? throw new RuntimeException("Metal type {$id} is missing.");
            if ((float) $type->rate == 0.0) {
                $type->fill(['rate' => $rate, 'editor' => $this->user, 'edited_at' => now()])->save();
                $this->command?->info("Metal rate: {$type->name} = {$rate} AED / pure g");
            }
        }

        // the karat rates: only when 22K is unpriced — 22K / 21K / 18K the figures the rate feed
        // tests quote (462.50 / 443.50 / 380.00), every other karat derived by MetalRates::sync()
        if (MetalRates::for('22') == 0.0 && (float) DB::table('tbl_config')->where('id', 1)->value('metal_rate') == 0.0) {
            MetalRates::set('22', 462.50, $this->user);
            MetalRates::sync($this->user);
            MetalRates::set('21', 443.50, $this->user);
            MetalRates::set('18', 380.00, $this->user);
            $this->command?->info('Gold karat rates set: '.json_encode(MetalRates::all()));
        }

        // branch 1 trades Gold + Silver + Platinum, branch 2 Gold + Silver (Metal::syncBranch(), as the branch forms)
        Metal::syncBranch(1, [Metal::GOLD, self::SILVER, self::PLATINUM]);
        Metal::syncBranch(2, [Metal::GOLD, self::SILVER]);
    }

    private function items(): void
    {
        $new = [
            // code, karat, description, purity, barcodeable (1 = barcoded, 2 = by weight), taxable, metal
            ['DEMO-SLV925-CH', '925', 'DEMO SILVER 925 CHAIN', 0.925, 1, 1, self::SILVER],
            ['DEMO-SLV999-BAR', '999', 'DEMO SILVER 999 BAR', 0.999, 2, 2, self::SILVER],
            ['DEMO-SLV925-SCRAP', '925', 'DEMO SILVER 925 SCRAP', 0.925, 2, 2, self::SILVER],
            ['DEMO-PT950-RING', '950', 'DEMO PLATINUM 950 RING', 0.95, 1, 1, self::PLATINUM],
            ['DEMO-PT9995-BAR', '999.5', 'DEMO PLATINUM 999.5 BAR', 0.9995, 2, 2, self::PLATINUM],
        ];

        foreach ($new as [$code, $karat, $description, $purity, $barcodeable, $taxable, $metal]) {
            // ModaladditemController::store()
            $id = DB::table('tbl_item')->insertGetId([
                'karat' => $karat,
                'item_code' => $code,
                'standard_purity' => $purity,
                'actual_purity' => $purity,
                'description' => $description,
                'taxable' => $taxable,
                'barcodeable' => $barcodeable,
                'category_id' => null,
                'metal_type_id' => Metal::normalise($metal),
                'vat_code_id' => null,
            ]);
            Metal::flush();
            recordItemAudit($id, 'Added', $this->user);
            $this->items[$code] = $id;
        }

        // the existing gold items the demo reuses (by code)
        foreach (['22KR', '22KCH', 'Mix 22K', 'USED GOLD', '999', 'Scrap'] as $code) {
            $this->items[$code] = (int) (DB::table('tbl_item')->where('item_code', $code)->where('metal_type_id', Metal::GOLD)->value('id')
                ?? throw new RuntimeException("Gold item {$code} is missing."));
        }
    }

    private function accounts(): void
    {
        foreach ([1 => ['DEMO Bank - Main Branch'], 2 => ['DEMO Cash - Branch 2']] as $branch => $names) {
            foreach ($names as $name) {
                // CreateAccount: parentcategory = the type itself, no opening
                $id = (int) DB::table('tbl_account')->insertGetId([
                    'name' => $name,
                    'type' => 1,
                    'parentcategory' => 1,
                    'parent_account' => 0,
                    'description' => 'Demo account (MetalDemoSeeder)',
                    'currency' => 1,
                    'branch' => $branch,
                    'opening_edit_date' => $this->today,
                    'opening_editor' => $this->user,
                    'currency_opening_balance' => 0,
                    'opening_from_party' => 0,
                ]);
                $this->accounts[$branch][] = $id;
            }
        }
        // branch 1 also has its own Cash On Hand
        $cash = DB::table('tbl_account')->where('branch', 1)->where('type', 1)->where('name', 'not like', 'DEMO %')->orderBy('id')->value('id');
        $this->accounts[1] = [(int) ($cash ?? $this->accounts[1][0]), $this->accounts[1][0]];
        $this->accounts[2] = [$this->accounts[2][0], $this->accounts[2][0]];
    }

    private function parties(): void
    {
        $list = [
            // key, name, party type (1 Retail, 2 Business, 5 Online), branch, phone
            'alnoor' => ['DEMO Al Noor Jewellers', 2, 1, '+971501000001'],
            'fatima' => ['DEMO Fatima Hassan', 1, 1, '+971501000002'],
            'ahmed' => ['DEMO Ahmed Karim', 1, 1, '+971501000003'],
            'bullion' => ['DEMO Golden Bullion Trading', 2, 1, '+971501000004'],
            'refinery' => ['DEMO Emirates Refinery', 2, 1, '+971501000005'],
            'dubaigold' => ['DEMO Dubai Gold Wholesale', 2, 1, '+971501000006'],
            'silverline' => ['DEMO Silverline Supplies', 2, 1, '+971501000007'],
            // no "Metal" in a party name: MetalFixingPerMetalTest asserts the Open Position modal never says it
            'mixed' => ['DEMO Mixed Trade LLC', 2, 1, '+971501000008'],
            'platinum' => ['DEMO Platinum House', 2, 1, '+971501000009'],
            'sara' => ['DEMO Sara Online Shopper', 5, 1, '+971501000010'],
            'khalid' => ['DEMO Khalid Branch 2 Customer', 1, 2, '+971501000011'],
            'silvertrader' => ['DEMO Branch 2 Silver Trader', 2, 2, '+971501000012'],
        ];

        foreach ($list as $key => [$name, $type, $branch, $phone]) {
            $business = $type === 2;
            // Party::createInBranches() with the columns CreateParty stores (TestPartySeeder's set)
            $ids = Party::createInBranches([
                'type' => $type,
                'party_name' => $name,
                'description' => 'Demo party for the per-metal reports (MetalDemoSeeder). Not a real person or business.',
                'contact_number' => $phone,
                'email' => '',
                'trn' => '',
                'currency' => 1,
                'opening_edit_date' => $this->today,
                'opening_editor' => 0,
                'currency_opening_balance' => 0,
                'currency_opening_creditdebit' => 0,
                'metal_opening_balance' => 0,
                'metal_opening_creditdebit' => 0,
                'metal_opening_metal_type_id' => Metal::GOLD,
                'placeofbirth' => 'Dubai',
                'birthday' => '1985-03-10',
                'pid' => '',
                'nationality' => 'United Arab Emirates',
                'resedentialstatus' => 'UAE Resident',
                'address' => 'Demo address, Gold Souk, Deira (fictional)',
                'sourceoffund' => $business ? 'Business' : 'Savings',
                'politicalconnection' => 'No',
                'employmentstatus' => $business ? 'Self-employed' : 'Employed',
                'employmentdetails' => $business ? 'Jewellery trade' : 'Private sector',
            ], [$branch]);

            $this->parties[$key] = (int) ($ids[$branch] ?? throw new RuntimeException("Party {$name} could not be created (duplicate phone?)."));
        }
        $this->count('parties', count($this->parties));
    }

    // ------------------------------------------------------------------ the documents

    private function documents(): void
    {
        $p = $this->parties;
        $d = fn (int $daysAgo): string => date('Y-m-d', strtotime($this->today.' -'.$daysAgo.' days'));

        // ---- party openings (Party > Opening balances): a debit = the party owes us ----
        $this->partyOpening($p['alnoor'], currency: 50000, currencyDebit: true);
        $this->partyOpening($p['dubaigold'], metal: 150, metalDebit: true, metalType: Metal::GOLD);
        $this->partyOpening($p['silverline'], currency: 25000, currencyDebit: false, metal: 2000, metalDebit: false, metalType: self::SILVER);

        // ---- metal openings: the stock the shop starts with (from the branch's shareholder) ----
        $this->metalOpening(1, $d(90), [
            $this->openLine('Mix 22K', 3500, 8),
            $this->openLine('999', 2000, 2),
            $this->openLine('USED GOLD', 400, 0),
            $this->openPieces('22KR', [4.215, 5.130, 6.020, 4.880, 7.105, 5.560, 6.340, 4.975], 25),
            $this->openPieces('22KCH', [18.250, 22.410, 15.875, 29.600, 24.120, 20.335], 20),
            $this->openPieces('DEMO-SLV925-CH', [22.5, 31.2, 45.0, 28.4, 36.8, 20.6, 41.3, 25.9, 33.3, 38.7, 27.1, 30.0], 4),
            $this->openLine('DEMO-SLV999-BAR', 30000, 0.2),
            $this->openPieces('DEMO-PT950-RING', [6.420, 7.850, 5.910, 8.630, 6.990, 7.240], 60),
            $this->openLine('DEMO-PT9995-BAR', 200, 1),
        ]);
        $this->metalOpening(2, $d(89), [
            $this->openLine('Mix 22K', 600, 8),
            $this->openPieces('22KR', [5.010, 4.660, 6.230, 5.440], 25),
            $this->openPieces('DEMO-SLV925-CH', [24.2, 29.8, 35.5, 26.7], 4),
            $this->openLine('DEMO-SLV999-BAR', 5000, 0.2),
        ]);

        // ---- sales: Fix wholesale to the big customer (> 1,000,000 AED) ----
        $this->invoice(InvoiceMath::WHOLESALE, 1, $p['alnoor'], $d(85), 'DEMO-INV-ALNOOR-1', fix: true, lines: [
            $this->weightLine('Mix 22K', 2500, ['unitmaking' => 12]),
            ...$this->barcodeLines('22KCH', 1, 2, ['unitmaking' => 20]),
        ]);

        // ---- purchases: Fix bills from two suppliers ----
        $this->bill($p['bullion'], 1, $d(82), 'DEMO-BILL-BULLION-1', fix: true, lines: [
            $this->weightLine('999', 1000, ['totalmaking' => 2000]),
        ]);
        $this->bill($p['refinery'], 1, $d(80), 'DEMO-BILL-REFINERY-1', fix: true, lines: [
            $this->weightLine('999', 500, ['totalmaking' => 1000]),
        ]);

        // ---- Unfix wholesale invoice, MIXED gold + silver: the customer owes both metals ----
        $this->invoice(InvoiceMath::WHOLESALE, 1, $p['dubaigold'], $d(76), 'DEMO-INV-DUBAIGOLD-1', fix: false, lines: [
            $this->weightLine('Mix 22K', 600, ['unitmaking' => 10]),
            $this->weightLine('DEMO-SLV999-BAR', 3000, ['unitmaking' => 0.3]),
        ]);

        // ---- Unfix bill of silver scrap: we owe the supplier silver ----
        $this->bill($p['silverline'], 1, $d(72), 'DEMO-BILL-SILVERLINE-1', fix: false, lines: [
            $this->weightLine('DEMO-SLV925-SCRAP', 6000, ['totalmaking' => 600]),
        ]);

        // ---- Unfix bill of platinum (barcoded rings + a bar): we owe platinum ----
        $this->bill($p['platinum'], 1, $d(68), 'DEMO-BILL-PLATINUM-1', fix: false, lines: [
            $this->pieceLine('DEMO-PT950-RING', [6.100, 5.850, 7.020, 6.480], ['totalmaking' => 800]),
            $this->weightLine('DEMO-PT9995-BAR', 300, ['totalmaking' => 450]),
        ]);

        // ---- Fix invoice MIXED gold + silver, then a Fix bill MIXED with Hedge (one fixing per metal) ----
        $this->invoice(InvoiceMath::WHOLESALE, 1, $p['mixed'], $d(62), 'DEMO-INV-MIXED-1', fix: true, lines: [
            ...$this->barcodeLines('22KCH', 1, 2, ['unitmaking' => 22]),
            ...$this->barcodeLines('DEMO-SLV925-CH', 1, 5, ['unitmaking' => 5]),
        ]);
        $this->bill($p['mixed'], 1, $d(56), 'DEMO-BILL-MIXED-HEDGE-1', fix: true, hedge: true, lines: [
            $this->weightLine('Scrap', 400, ['totalmaking' => 0]),
            $this->weightLine('DEMO-SLV925-SCRAP', 2000, ['totalmaking' => 0]),
        ]);

        // ---- stand-alone silver fixing: we fix 3,000 g of the silver we owe Silverline ----
        $this->fixing($p['silverline'], 1, $d(52), 'DEMO-FIX-SILVER-1', type: 0, metal: self::SILVER, pweight: 3000, grate: 3.50);

        // ---- metal voucher, gold + silver lines: Dubai Gold delivers part of what it owes ----
        $this->metalVoucher($p['dubaigold'], 1, $d(47), 'DEMO-MTV-DUBAIGOLD-1', type: 2, lines: [
            ['item' => '999', 'gweight' => 200],
            ['item' => 'DEMO-SLV999-BAR', 'gweight' => 1000],
        ]);

        // ---- sales return (Fix) and purchase return (Fix) ----
        $this->salesReturn($p['alnoor'], 1, $d(45), 'DEMO-SR-ALNOOR-1', [
            $this->weightLine('Mix 22K', 50, ['subtotal' => round(50 * MetalRates::for('22') + 600, 2)]),
        ]);
        $this->purchaseReturn($p['bullion'], 1, $d(41), 'DEMO-PR-BULLION-1', [
            $this->weightLine('999', 100, ['totalmaking' => 200, 'item_details' => '00'.$this->items['999']]),
        ]);

        // ---- metal exchange: old gold remade into 22K ----
        $this->exchange(1, $d(38), 'DEMO Exchange - used gold remade into 22K', [
            ['item' => 'USED GOLD', 'type' => ExchangeMath::TYPE_OUT, 'gweight' => 120, 'unitmaking' => 0],
            ['item' => 'Mix 22K', 'type' => ExchangeMath::TYPE_IN, 'gweight' => 116, 'unitmaking' => 6],
        ]);

        // ---- transfers branch 1 -> branch 2 (silver chain piece + silver bar by weight) ----
        $this->transferBarcode('DEMO-SLV925-CH', 1, 2, $d(34));
        $this->transferWeight('DEMO-SLV999-BAR', 1, 2, 2000, $d(34));

        // ---- branch 2: a retail Fix invoice (gold + silver, VAT) part paid, and an Unfix silver bill ----
        $this->invoice(InvoiceMath::RETAIL, 2, $p['khalid'], $d(30), 'DEMO-INV-KHALID-1', fix: true, tax: true, payFraction: 0.5, lines: [
            ...$this->barcodeLines('22KR', 2, 1, ['subtotal' => 3150]),
            ...$this->barcodeLines('DEMO-SLV925-CH', 2, 1, ['subtotal' => 420]),
        ]);
        $this->bill($p['silvertrader'], 2, $d(27), 'DEMO-BILL-SILVERTRADER-1', fix: false, lines: [
            $this->weightLine('DEMO-SLV999-BAR', 1500, ['totalmaking' => 150]),
        ]);

        // ---- metal revaluation: the making of the 22K stock re-stated (posted) ----
        $this->revaluation(1, $d(25), 'DEMO-REVAL-1', 'Mix 22K', 9.0);

        // ---- small retail customer: a platinum ring, mostly paid at the counter ----
        $this->invoice(InvoiceMath::RETAIL, 1, $p['fatima'], $d(21), 'DEMO-INV-FATIMA-1', fix: true, tax: true, payAmount: 1000, lines: [
            ...$this->barcodeLines('DEMO-PT950-RING', 1, 1, ['subtotal' => 1250]),
        ]);

        // ---- Ahmed: a 22K ring on credit (settled today by a receipt) ----
        $this->invoice(InvoiceMath::RETAIL, 1, $p['ahmed'], $d(14), 'DEMO-INV-AHMED-1', fix: true, tax: true, lines: [
            ...$this->barcodeLines('22KR', 1, 1, ['subtotal' => 2800]),
        ]);

        // ---- Dubai Gold: sells (fixes) 100 g of the gold it owes; payments on account ----
        $this->fixing($p['dubaigold'], 1, $d(9), 'DEMO-FIX-GOLD-1', type: 1, metal: Metal::GOLD, pweight: 100, grate: round(MetalRates::for('22') / 0.92, 2));
        $this->money($p['bullion'], 1, $d(7), 'DEMO-PAY-BULLION-1', type: 1, amount: 400000, method: 5);
        $this->money($p['alnoor'], 1, $d(4), 'DEMO-REC-ALNOOR-1', type: 2, amount: 150000, method: 5);
        $this->money($p['fatima'], 1, $d(2), 'DEMO-REC-FATIMA-1', type: 2, amount: 200, method: 1);

        // ---- TODAY (Daily Report) ----
        $this->invoice(InvoiceMath::RETAIL, 1, $p['ahmed'], $this->today, 'DEMO-INV-AHMED-2', fix: true, tax: true, payFraction: 1.0, lines: [
            ...$this->barcodeLines('22KR', 1, 1, ['subtotal' => 2650]),
            ...$this->barcodeLines('DEMO-SLV925-CH', 1, 1, ['subtotal' => 380]),
        ]);
        $this->invoice(InvoiceMath::RETAIL, 1, $p['sara'], $this->today, 'DEMO-INV-SARA-1', fix: true, tax: true, payFraction: 1.0, lines: [
            ...$this->barcodeLines('DEMO-SLV925-CH', 1, 2, ['subtotal' => 300]),
        ]);
        $this->invoice(InvoiceMath::WHOLESALE, 1, $p['dubaigold'], $this->today, 'DEMO-INV-DUBAIGOLD-2', fix: false, lines: [
            $this->weightLine('DEMO-SLV999-BAR', 1500, ['unitmaking' => 0.3]),
        ]);
        $this->bill($p['silverline'], 1, $this->today, 'DEMO-BILL-SILVERLINE-2', fix: false, lines: [
            $this->weightLine('DEMO-SLV925-SCRAP', 800, ['totalmaking' => 80]),
        ]);
        $this->fixing($p['mixed'], 1, $this->today, 'DEMO-FIX-SILVER-2', type: 0, metal: self::SILVER, pweight: 500, grate: 3.50);
        $this->money($p['silverline'], 1, $this->today, 'DEMO-PAY-SILVERLINE-1', type: 1, amount: 10000, method: 5);

        // fully settled today: Ahmed (receipt), Emirates Refinery (payment), Dubai Gold's money (it still owes metal)
        $this->settle($p['ahmed'], 1, 'DEMO-REC-AHMED-1', method: 1);
        $this->settle($p['refinery'], 1, 'DEMO-PAY-REFINERY-1', method: 5);
        $this->settle($p['dubaigold'], 1, 'DEMO-REC-DUBAIGOLD-1', method: 5);
    }

    // ------------------------------------------------------------------ line builders

    private function item(string $code): object
    {
        return DB::table('tbl_item')->where('id', $this->items[$code])->first();
    }

    /** Base line fields of an item (what the item picker fills in). */
    private function base(string $code): array
    {
        $item = $this->item($code);

        return [
            'item_id' => (int) $item->id,
            'description' => trim((string) $item->description),
            'purity' => (float) $item->standard_purity,
            'karat' => (string) $item->karat,
            'taxable' => (int) $item->taxable,
            'barcodeable' => (int) $item->barcodeable,
            'tax_code' => null,
        ];
    }

    /** A by-weight (non-barcoded) line. */
    private function weightLine(string $code, float $gweight, array $extra = []): array
    {
        $line = $this->base($code);

        return $extra + $line + [
            'item_details_id' => $line['item_id'],
            'quantity' => 1,
            'gweight' => $gweight,
        ];
    }

    /** A barcoded line bought in: one piece row per weight (Bill pieces modal). */
    private function pieceLine(string $code, array $weights, array $extra = []): array
    {
        return $extra + $this->base($code) + [
            'quantity' => count($weights),
            'gweight' => round(array_sum($weights), 3),
            'pieces' => array_map(fn ($w) => [
                'dgweight' => $w, 'dgweighttag' => $w, 'dremarks' => '', 'dlocation' => 0,
                'dbarcode' => 'NEW', 'did' => null, 'dnotavailable' => '',
            ], $weights),
        ];
    }

    /** $n lines of available barcodes of an item in a branch (one line per scanned piece). */
    private function barcodeLines(string $code, int $branch, int $n, array $extra = []): array
    {
        $rows = DB::table('tbl_item_barcode')
            ->where('item_id', $this->items[$code])->where('branch', $branch)
            ->where('available', 0)->where('layaway', 0)->where('soldtoshopify', 0)
            ->whereNotIn('id', $this->usedBarcodes ?: [0])
            ->orderBy('id')->limit($n)->get();

        if ($rows->count() < $n) {
            throw new RuntimeException("Not enough {$code} pieces in stock in branch {$branch}.");
        }

        return $rows->map(function ($b) use ($code, $extra) {
            $this->usedBarcodes[] = (int) $b->id;

            return $extra + $this->base($code) + [
                'item_details_id' => (int) $b->id,
                'quantity' => 1,
                'gweight' => (float) $b->gweight,
                'pweight' => (float) $b->pweight,
            ];
        })->all();
    }

    private function openLine(string $code, float $gweight, float $unitmaking): array
    {
        return $this->base($code) + ['quantity' => 1, 'gweight' => $gweight, 'unitmaking' => $unitmaking, 'totalmaking' => null, 'pieces' => []];
    }

    private function openPieces(string $code, array $weights, float $unitmaking): array
    {
        return $this->base($code) + [
            'quantity' => count($weights),
            'gweight' => round(array_sum($weights), 3),
            'unitmaking' => $unitmaking,
            'totalmaking' => null,
            'pieces' => array_map(fn ($w) => ['gweight' => $w, 'gweighttag' => $w, 'remarks' => '', 'location' => 0], $weights),
        ];
    }

    // ------------------------------------------------------------------ document writers (the app's save paths)

    private function ozRate(): float
    {
        return (float) TransactionMath::defaultOzRate();
    }

    private function usdAed(): float
    {
        return (float) cfg('usd_aed_rate') ?: 3.674;
    }

    /** Create Invoice / Create Invoice Wholesale: InvoiceMath::recompute() then InvoiceSaver::create(). */
    private function invoice(string $mode, int $branch, int $party, string $date, string $ref, bool $fix, array $lines, bool $tax = false, bool $hedge = false, ?float $payFraction = null, ?float $payAmount = null): int
    {
        $data = [
            'branch' => $branch,
            'party' => $party,
            'date' => $date,
            'invoicetype' => $fix ? 2 : 1,
            'invoicehedgetype' => $hedge ? 1 : 2,
            'invoicetax' => $tax ? 1 : 2,
            'invoiceterm' => 1,
            'invoicerefnumber' => $ref,
            'memo' => 'DEMO '.$ref,
            // an Unfix document prices no metal: the entry pages zero Rate (Ounce)
            'metalozrate' => $fix ? $this->ozRate() : 0,
            'metalexchangerate' => $this->usdAed(),
            'currency' => 1,
            'exchangerate' => 1,
            'roundingamount' => 0,
            'credit' => 0,
            'salesman' => 0,
            'karatrates' => true,
            'payments' => [],
            'items' => $lines,
        ];

        $data = InvoiceMath::recompute($data, $mode);
        Metal::assertTradedAt($branch, array_column($data['items'], 'item_id'));

        if ($mode === InvoiceMath::RETAIL && ($payFraction !== null || $payAmount !== null)) {
            $amount = $payAmount ?? round((float) $data['total'] * $payFraction, 2);
            $data['payments'] = [['method' => 1, 'bank_account' => $this->accounts[$branch][0], 'amount' => $amount]];
        }

        $id = InvoiceSaver::create($data, $mode);
        $this->count('invoices ('.($fix ? 'Fix' : 'Unfix').')');

        return $id;
    }

    /** Enter Bill Wholesale: BillWriter::normalize() then BillWriter::create(). */
    private function bill(int $party, int $branch, string $date, string $ref, bool $fix, array $lines, bool $hedge = false): int
    {
        $oz = $fix ? $this->ozRate() : 0.0;
        $data = [
            'branch' => $branch,
            'party' => $party,
            'date' => $date,
            'billtype' => $fix ? 2 : 1,
            'billhedgetype' => $hedge ? 1 : 2,
            'billtax' => 2,
            'purchaser' => $this->user,
            'billrefnumber' => $ref,
            'metalozrate' => $oz,
            'metalgrate' => BillMath::gramRateFromOzRate($oz, $this->usdAed()),
            'metalexchangerate' => $this->usdAed(),
            'currency' => 1,
            'exchangerate' => 1,
            'roundoff' => 0,
            'supplier_credit' => 0,
            'karatrates' => true,
            'payments' => [],
            'details' => $lines,
        ];

        Metal::assertTradedAt($branch, array_column($lines, 'item_id'), 'data.branch');
        $data = BillWriter::normalize($data, BillMath::WHOLESALE, 'create');
        $result = DB::transaction(fn () => BillWriter::create($data, $this->user));
        $this->count('bills ('.($fix ? 'Fix' : 'Unfix').($hedge ? ', hedge' : '').')');

        return (int) $result['id'];
    }

    private function salesReturn(int $party, int $branch, string $date, string $ref, array $lines): void
    {
        $data = [
            'branch' => $branch, 'party' => $party, 'date' => $date,
            'salesreturntype' => 2, 'salesreturntax' => 2, 'salesreturnrefnumber' => $ref,
            'metalozrate' => $this->ozRate(),
            'metalgrate' => BillMath::gramRateFromOzRate($this->ozRate(), $this->usdAed()),
            'metalexchangerate' => $this->usdAed(),
            'currency' => 1, 'exchangerate' => 1, 'roundoff' => 0,
            'reason' => null, 'details' => $lines,
        ];
        Metal::assertTradedAt($branch, array_column($lines, 'item_id'));
        $data = SalesReturnWriter::recompute($data);
        DB::transaction(fn () => SalesReturnWriter::create($data));
        $this->count('sales returns');
    }

    private function purchaseReturn(int $party, int $branch, string $date, string $ref, array $lines): void
    {
        $data = [
            'branch' => $branch, 'party' => $party, 'date' => $date,
            'purchasereturntype' => 2, 'purchasereturntax' => 2, 'purchasereturnrefnumber' => $ref,
            'metalozrate' => $this->ozRate(),
            'metalgrate' => BillMath::gramRateFromOzRate($this->ozRate(), $this->usdAed()),
            'metalexchangerate' => $this->usdAed(),
            'currency' => 1, 'exchangerate' => 1, 'roundoff' => 0,
            'reason' => null, 'details' => $lines,
        ];
        $data = PurchaseReturnWriter::recompute($data, PurchaseReturnForm::vatOnMaking('create'));
        Metal::assertTradedAt($branch, array_column($lines, 'item_id'));
        DB::transaction(fn () => PurchaseReturnWriter::create($data));
        $this->count('purchase returns');
    }

    /** Fix Metal (CreateFixMetal::handleRecordCreation()): type 0 = Buy (currency to metal), 1 = Sell. */
    private function fixing(int $party, int $branch, string $date, string $ref, int $type, int $metal, float $pweight, float $grate): void
    {
        $data = [
            'fixingrefnumber' => $ref,
            'type' => $type,
            'metalgrate' => $grate,
            'metalozrate' => TransactionMath::gToOz($grate, $this->usdAed()),
            'metalexchangerate' => $this->usdAed(),
            'date' => $date,
            'party' => $party,
            'currency' => 1,
            'exchangerate' => 1,
            'memo' => 'DEMO '.($type === 0 ? 'Buy' : 'Sell').' fixing of '.Metal::label($metal),
            'pweight' => $pweight,
            'amount' => round($pweight * $grate, 2),
            'metal_type_id' => $metal,
            'branch' => $branch,
        ];

        DB::transaction(function () use ($data) {
            $record = new FixMetal(FixMetalForm::columns($data) + ['branch' => (int) $data['branch'], 'creator' => $this->user]);
            $record->save();
            recordFixMetalAudit($record->getKey(), 'Added', $this->user);
        });
        $this->count('fixings (stand-alone)');
    }

    /** Receive / Pay money (TransactionCurrencyActions::store()). type 1 = Pay, 2 = Receive. */
    private function money(int $party, int $branch, string $date, string $ref, int $type, float $amount, int $method): void
    {
        TransactionCurrencyActions::store([
            'transactionrefnumber' => $ref,
            'type' => $type,
            'method' => $method,
            'date' => $date,
            'party' => $party,
            'currency' => 1,
            'memo' => 'DEMO '.($type === 2 ? 'receipt' : 'payment'),
            'bank_account' => $this->accounts[$branch][$method === 1 ? 0 : 1],
            'amount' => $amount,
            'branch' => $branch,
        ]);
        $this->count($type === 2 ? 'receipts' : 'payments');
    }

    /** A receipt / payment of exactly the party's money balance today (the party is then settled in money). */
    private function settle(int $party, int $branch, string $ref, int $method): void
    {
        $balance = round((float) (PartyBalanceService::balances([$party])[$party][2] ?? 0), 2);
        if (abs($balance) < 0.005) {
            return;
        }
        $this->money($party, $branch, $this->today, $ref, $balance > 0 ? 2 : 1, abs($balance), $method);
    }

    /** Enter Metal Transaction (TransactionMetalActions::store()): type 1 = pay metal out, 2 = receive. */
    private function metalVoucher(int $party, int $branch, string $date, string $ref, int $type, array $lines): void
    {
        TransactionMetalActions::store([
            'kind' => MetalTransactionKind::NORMAL,
            'transactionrefnumber' => $ref,
            'type' => $type,
            'metalozrate' => 0,
            'metalgrate' => 0,
            'metalexchangerate' => $this->usdAed(),
            'date' => $date,
            'party' => $party,
            'memo' => 'DEMO metal '.($type === 2 ? 'received' : 'paid'),
            'branch' => $branch,
            'items' => array_map(fn ($l) => [
                'item_id' => $this->items[$l['item']],
                'purity' => (float) $this->item($l['item'])->standard_purity,
                'quantity' => 1,
                'gweight' => $l['gweight'],
            ], $lines),
        ]);
        $this->count('metal vouchers');
    }

    /** Open Metal (CreateOpening): from the branch's shareholder. */
    private function metalOpening(int $branch, string $date, array $lines): void
    {
        $shareholder = (int) DB::table('tbl_party')->where('branch', $branch)->where('is_system', 1)->orderBy('id')->value('id');
        $data = ['branch' => $branch, 'date' => $date, 'from_party' => $shareholder, 'lines' => $lines];

        OpeningForm::validate($data, isNew: true);

        DB::transaction(function () use ($data, $branch) {
            $id = DB::table('tbl_opening')->insertGetId(OpeningForm::headerTotals($data) + [
                'creator' => $this->user,
                'branch' => $branch,
            ]);
            foreach ($data['lines'] as $line) {
                ExchangeMath::applyOpeningLine($id, $branch, $line);
            }
            recordOpeningAudit($id, 'Added', $this->user);
        });
        $this->count('metal openings');
    }

    /** Exchange Metal (CreateExchangeMetal): by-weight lines out (type 1) and in (type 2). */
    private function exchange(int $branch, string $date, string $memo, array $lines): void
    {
        DB::transaction(function () use ($branch, $date, $memo, $lines) {
            $id = DB::table('tbl_exchange_metal')->insertGetId([
                'date' => $date,
                'branch' => $branch,
                'creator' => $this->user,
                'memo' => $memo,
            ]);
            foreach ($lines as $l) {
                ExchangeMath::applyExchangeLine($id, $branch, $this->base($l['item']) + [
                    'item_details_id' => $this->items[$l['item']],
                    'quantity' => 1,
                    'gweight' => $l['gweight'],
                    'unitmaking' => $l['unitmaking'],
                    'totalmaking' => null,
                    'type' => $l['type'],
                    'pieces' => [],
                ]);
            }
            recordExchangeMetalAudit($id, 'Added', $this->user);
        });
        $this->count('metal exchanges');
    }

    private function transferBarcode(string $code, int $from, int $to, string $date): void
    {
        $line = $this->barcodeLines($code, $from, 1)[0];
        TransferMetal::transfer([
            'typetransfermetal' => 1,
            'itemidtransfermetal' => $line['item_id'],
            'itemdetailsidtransfermetal' => $line['item_details_id'],
            'frombranchtransfermetal' => $from,
            'tobranchtransfermetal' => $to,
            'quantitytransfermetal' => 1,
            'gweighttransfermetal' => $line['gweight'],
            'puritytransfermetal' => $line['purity'],
            'pweighttransfermetal' => $line['pweight'],
            'transfermetaldate' => $date,
        ]);
        $this->count('transfers');
    }

    private function transferWeight(string $code, int $from, int $to, float $gweight, string $date): void
    {
        $item = $this->item($code);
        TransferMetal::transfer([
            'typetransfermetal' => 2,
            'itemidtransfermetal' => (int) $item->id,
            'itemdetailsidtransfermetal' => (int) $item->id,
            'frombranchtransfermetal' => $from,
            'tobranchtransfermetal' => $to,
            'quantitytransfermetal' => 1,
            'gweighttransfermetal' => $gweight,
            'puritytransfermetal' => (float) $item->standard_purity,
            'pweighttransfermetal' => round($gweight * (float) $item->standard_purity, 3),
            'transfermetaldate' => $date,
        ]);
        $this->count('transfers');
    }

    /** Non-barcode revaluation: a draft with one item's new making rate, then posted. */
    private function revaluation(int $branch, string $date, string $reference, string $code, float $newUnitMaking): void
    {
        $draft = MetalRevaluationWriter::saveDraft(
            ['reference' => $reference, 'date' => $date, 'branch' => $branch, 'description' => 'DEMO making of the 22K stock re-stated'],
            [],
            [$this->items[$code] => ['new_unitmaking' => $newUnitMaking]],
            $this->user,
        );
        if ($draft['id'] > 0) {
            MetalRevaluationWriter::post($draft['id'], $this->user);
            $this->count('metal revaluations');
        }
    }

    /** Party > Opening balances (PartyOpeningAction): a debit = the party owes us; from the branch's shareholder. */
    private function partyOpening(int $partyId, float $currency = 0, bool $currencyDebit = true, float $metal = 0, bool $metalDebit = true, int $metalType = Metal::GOLD): void
    {
        $record = Party::findOrFail($partyId);
        $before = capturePartyOpeningState($partyId);
        $shareholder = (int) DB::table('tbl_party')->where('branch', $record->branch)->where('is_system', 1)->orderBy('id')->value('id');

        $record->forceFill([
            'opening_edit_date' => $this->today,
            'opening_editor' => $this->user,
            'metal_opening_balance' => $metal,
            'currency_opening_balance' => $currency,
            'currency_opening_creditdebit' => $currencyDebit ? 1 : 0,
            'metal_opening_creditdebit' => $metalDebit ? 1 : 0,
            'metal_opening_metal_type_id' => Metal::normalise($metalType),
            'opening_from_party' => ($metal != 0 || $currency != 0) ? $shareholder : 0,
        ])->save();
        recordPartyOpeningAudit($partyId, 'Edited', $this->user, $before);
        $this->count('party openings');
    }

    private function count(string $what, int $n = 1): void
    {
        $this->created[$what] = ($this->created[$what] ?? 0) + $n;
    }

    // ------------------------------------------------------------------ removal

    /**
     * Delete everything an earlier run created (by the markers above) and put the stock back.
     * Safe to call when nothing is there. Returns the number of rows removed per table.
     *
     * @return array<string, int>
     */
    public static function remove(): array
    {
        $out = [];
        $ids = fn (string $table, string $column, array $values, string $select = 'id') => $values === []
            ? [] : DB::table($table)->whereIn($column, $values)->pluck($select)->map(fn ($v) => (int) $v)->unique()->values()->all();
        $del = function (string $table, string $column, array $values) use (&$out) {
            if ($values !== []) {
                $out[$table] = ($out[$table] ?? 0) + DB::table($table)->whereIn($column, $values)->delete();
            }
        };

        $parties = DB::table('tbl_party')->where('party_name', 'like', 'DEMO %')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $items = DB::table('tbl_item')->where('item_code', 'like', 'DEMO-%')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $accounts = DB::table('tbl_account')->where('name', 'like', 'DEMO %')->pluck('id')->map(fn ($v) => (int) $v)->all();

        $invoices = $ids('tbl_invoice', 'party', $parties);
        $bills = $ids('tbl_bill', 'party', $parties);
        $salesReturns = $ids('tbl_sales_return', 'party', $parties);
        $purchaseReturns = $ids('tbl_purchase_return', 'party', $parties);
        $fixings = $ids('tbl_fix_metal', 'party', $parties);
        $money = $ids('tbl_transaction_currency', 'party', $parties);
        $vouchers = array_values(array_unique(array_merge($ids('tbl_transaction_metal_main', 'party', $parties), $ids('tbl_transaction_metal_main', 'to_party', $parties))));
        $exchanges = DB::table('tbl_exchange_metal')->where('memo', 'like', 'DEMO %')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $openings = $ids('tbl_opening_details', 'item_id', $items, 'opening_id');
        $transfers = $ids('tbl_transfer_metal', 'item_id', $items);
        $revaluations = DB::table('tbl_metal_revaluation')->where('reference', 'like', 'DEMO-%')->pluck('id')->map(fn ($v) => (int) $v)->all();

        if ($parties === [] && $items === [] && $accounts === [] && $exchanges === [] && $revaluations === []) {
            return [];
        }

        DB::transaction(function () use (&$out, $del, $parties, $items, $accounts, $invoices, $bills, $salesReturns, $purchaseReturns, $fixings, $money, $vouchers, $exchanges, $openings, $transfers, $revaluations) {
            // 1. put the by-weight stock back: the signed effect of every demo line, per item and branch
            $delta = [];
            $add = function (iterable $rows, int $sign) use (&$delta) {
                foreach ($rows as $r) {
                    $k = (int) $r->item_id.'|'.(int) $r->branch;
                    $delta[$k] ??= [(int) $r->item_id, (int) $r->branch, 0.0, 0.0, 0.0];
                    $delta[$k][2] += $sign * (float) $r->quantity;
                    $delta[$k][3] += $sign * (float) $r->gweight;
                    $delta[$k][4] += $sign * (float) $r->pweight;
                }
            };
            $byWeight = fn (string $table, string $column, array $docs) => $docs === [] ? [] : DB::table($table.' as d')
                ->join('tbl_item as i', 'i.id', '=', 'd.item_id')->where('i.barcodeable', 2)
                ->whereIn('d.'.$column, $docs)->get(['d.item_id', 'd.branch', 'd.quantity', 'd.gweight', 'd.pweight', ...($table === 'tbl_exchange_metal_details' ? ['d.type'] : [])]);

            $add($byWeight('tbl_invoice_details', 'invoice_id', $invoices), -1);
            $add($byWeight('tbl_bill_details', 'bill_id', $bills), +1);
            $add($byWeight('tbl_sales_return_details', 'salesreturn_id', $salesReturns), +1);
            $add($byWeight('tbl_purchase_return_details', 'purchasereturn_id', $purchaseReturns), -1);
            $add($byWeight('tbl_opening_details', 'opening_id', $openings), +1);
            $exchangeLines = collect($byWeight('tbl_exchange_metal_details', 'exchange_metal_id', $exchanges));
            $add($exchangeLines->where('type', ExchangeMath::TYPE_OUT), -1);
            $add($exchangeLines->where('type', ExchangeMath::TYPE_IN), +1);
            if ($vouchers !== []) {
                $voucherLines = DB::table('tbl_transaction_metal as d')->join('tbl_item as i', 'i.id', '=', 'd.item_id')->where('i.barcodeable', 2)
                    ->whereIn('d.transaction_metal_id', $vouchers)->where('d.to_party', 0)->get(['d.item_id', 'd.branch', 'd.quantity', 'd.gweight', 'd.pweight', 'd.type']);
                $add($voucherLines->where('type', 1), -1);
                $add($voucherLines->where('type', 2), +1);
            }
            if ($transfers !== []) {
                foreach (DB::table('tbl_transfer_metal')->whereIn('id', $transfers)->where('type', 2)->get() as $t) {
                    $add([(object) ['item_id' => $t->item_id, 'branch' => $t->from_branch, 'quantity' => $t->quantity, 'gweight' => $t->gweight, 'pweight' => $t->pweight]], -1);
                    $add([(object) ['item_id' => $t->item_id, 'branch' => $t->to_branch, 'quantity' => $t->quantity, 'gweight' => $t->gweight, 'pweight' => $t->pweight]], +1);
                }
            }
            if ($revaluations !== []) {
                foreach (DB::table('tbl_metal_revaluation_details as d')->join('tbl_metal_revaluation as r', 'r.id', '=', 'd.revaluation_id')
                    ->whereIn('d.revaluation_id', $revaluations)->where('r.status', MetalRevaluationWriter::STATUS_POSTED)->where('d.barcodeable', 2)
                    ->get(['d.item_id', 'd.branch', 'd.old_gweight', 'd.new_gweight', 'd.old_pweight', 'd.new_pweight']) as $r) {
                    $add([(object) ['item_id' => $r->item_id, 'branch' => $r->branch, 'quantity' => 0, 'gweight' => $r->new_gweight - $r->old_gweight, 'pweight' => $r->new_pweight - $r->old_pweight]], +1);
                }
            }
            foreach ($delta as [$item, $branch, $qty, $g, $pw]) {
                DB::table('tbl_item_nonbarcode')->where('item_id', $item)->where('branch', $branch)->update([
                    'rem_qty' => DB::raw('rem_qty - ('.$qty.')'),
                    'rem_gweight' => DB::raw('rem_gweight - ('.$g.')'),
                    'rem_pweight' => DB::raw('rem_pweight - ('.$pw.')'),
                ]);
            }
            $out['tbl_item_nonbarcode'] = DB::table('tbl_item_nonbarcode')
                ->where(fn ($q) => $q->whereIn('item_id', $items ?: [0])
                    ->orWhere(fn ($q) => $q->whereRaw('abs(rem_qty) < 0.0005 and abs(rem_gweight) < 0.0005 and abs(rem_pweight) < 0.0005')
                        ->whereIn('item_id', array_values(array_unique(array_map(fn ($d) => $d[0], $delta))) ?: [0])))
                ->delete();

            // 2. barcodes: pieces brought in by a demo document go, pieces of others it took out come back
            foreach ([
                [BillWriter::IN_TYPE, $bills], [SalesReturnForm::IN_TYPE, $salesReturns],
                [ExchangeMath::EXCHANGE_IN_TYPE, $exchanges], [ExchangeMath::OPENING_IN_TYPE, $openings], [5, $transfers],
            ] as [$inType, $docs]) {
                if ($docs !== []) {
                    $out['tbl_item_barcode'] = ($out['tbl_item_barcode'] ?? 0) + DB::table('tbl_item_barcode')->where('in_type', $inType)->whereIn('in_ref_id', $docs)->delete();
                }
            }
            foreach ([[2, $invoices], [ExchangeMath::EXCHANGE_IN_TYPE, $exchanges], [5, $transfers], [PurchaseReturnForm::OUT_TYPE, $purchaseReturns]] as [$outType, $docs]) {
                if ($docs !== []) {
                    DB::table('tbl_item_barcode')->where('out_type', $outType)->whereIn('out_ref_id', $docs)
                        ->update(['out_type' => 0, 'out_ref_id' => 0, 'out_ref_details_id' => 0, 'available' => 0]);
                }
            }
            $del('tbl_item_barcode', 'item_id', $items);

            // 3. the documents, their lines and their audit trails
            $del('tbl_invoice_details', 'invoice_id', $invoices);
            $del('tbl_invoice_audit', 'invoice_id', $invoices);
            $del('tbl_invoice', 'id', $invoices);
            $del('tbl_bill_details', 'bill_id', $bills);
            $del('tbl_bill_audit', 'bill_id', $bills);
            $del('tbl_bill', 'id', $bills);
            $del('tbl_sales_return_details', 'salesreturn_id', $salesReturns);
            $del('tbl_sales_return_audit', 'salesreturn_id', $salesReturns);
            $del('tbl_sales_return', 'id', $salesReturns);
            $del('tbl_purchase_return_details', 'purchasereturn_id', $purchaseReturns);
            $del('tbl_purchase_return_audit', 'purchasereturn_id', $purchaseReturns);
            $del('tbl_purchase_return', 'id', $purchaseReturns);
            $del('tbl_fix_metal_audit', 'fix_metal_id', $fixings);
            $del('tbl_fix_metal', 'id', $fixings);
            $del('tbl_transaction_currency_audit', 'transaction_currency_id', $money);
            $del('tbl_transaction_currency', 'id', $money);
            $del('tbl_transaction_metal', 'transaction_metal_id', $vouchers);
            $del('tbl_transaction_metal_audit', 'transaction_metal_id', $vouchers);
            $del('tbl_transaction_metal_main', 'id', $vouchers);
            $del('tbl_exchange_metal_details', 'exchange_metal_id', $exchanges);
            $del('tbl_exchange_metal_audit', 'exchange_metal_id', $exchanges);
            $del('tbl_exchange_metal', 'id', $exchanges);
            $del('tbl_opening_details', 'opening_id', $openings);
            $del('tbl_opening_audit', 'opening_id', $openings);
            $del('tbl_opening', 'id', $openings);
            $del('tbl_transfer_metal_audit', 'transfer_metal_id', $transfers);
            $del('tbl_transfer_metal', 'id', $transfers);
            $del('tbl_metal_revaluation_details', 'revaluation_id', $revaluations);
            $del('tbl_metal_revaluation_audit', 'revaluation_id', $revaluations);
            $del('tbl_metal_revaluation', 'id', $revaluations);

            // 4. master data
            $del('tbl_party_opening_audit', 'party_id', $parties);
            $del('tbl_party', 'id', $parties);
            $del('tbl_item_audit', 'item_id', $items);
            $del('tbl_item', 'id', $items);
            $del('tbl_account_opening_audit', 'account_id', $accounts);
            $del('tbl_account', 'id', $accounts);
        });

        Metal::flush();

        return $out;
    }
}
