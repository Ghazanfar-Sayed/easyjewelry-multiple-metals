<?php

namespace Tests\Feature;

use App\Filament\Pages\Barcodes\BarcodeHistory;
use App\Filament\Pages\FindTransactions;
use App\Filament\Resources\Parties\PartyResource;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use App\Services\TransactionSearch;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * App\Services\TransactionSearch and the two "Transaction Search" pages on top of it (classic
 * /transactionsearch, Filament Pages\FindTransactions), plus the History buttons on the parties.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back
 * (phpunit.xml pins sqlite :memory:, so it must be bypassed):
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/TransactionSearchTest.php
 *
 * The figures are odd on purpose (7345.67, 9.871 g) so nothing already in the database matches them.
 */
class TransactionSearchTest extends TestCase
{
    protected User $admin;

    /** @var array<string, int> the fixture ids */
    protected array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::query()->where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    protected function party(string $name, int $branch = 1): int
    {
        return (int) DB::table('tbl_party')->insertGetId([
            // (contact_number, currency, branch) is unique
            'type' => 1, 'party_name' => $name, 'contact_number' => '05'.random_int(10000000, 99999999), 'currency' => 1, 'branch' => $branch,
        ]);
    }

    protected function item(int $barcodeable): int
    {
        return (int) DB::table('tbl_item')->insertGetId([
            'karat' => '22', 'item_code' => 'FTTEST'.uniqid(), 'description' => 'Find test item',
            'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => $barcodeable, 'taxable' => 1,
        ]);
    }

    /** tbl_bill / tbl_invoice ids are not auto-increment (the legacy numbers them itself). */
    protected function numbered(string $table, array $row): int
    {
        $id = (int) DB::table($table)->max('id') + 1;
        DB::table($table)->insert(['id' => $id] + $row);

        return $id;
    }

    /** Party A's history across many tables, and a few documents of others around it. */
    protected function world(): void
    {
        $a = $this->ids['a'] = $this->party('FT Alpha '.uniqid());
        $b = $this->ids['b'] = $this->party('FT Beta '.uniqid());
        $item = $this->item(1);
        $me = (int) $this->admin->userid;
        $date = date('Y-m-d');

        $this->ids['invoice'] = $this->numbered('tbl_invoice', [
            'invoicetype' => 2, 'invoicerefnumber' => 'FT-INV', 'date' => $date, 'party' => $a, 'currency' => 1,
            'total' => 7345.67, 'subtotal' => 7000, 'totalgweight' => 12.345, 'totalpweight' => 11.308, 'branch' => 1, 'creator' => $me,
        ]);
        DB::table('tbl_invoice_details')->insert([
            'invoice_id' => $this->ids['invoice'], 'item_id' => $item, 'item_details_id' => 0, 'description' => 'Ring',
            'gweight' => 9.871, 'pweight' => 9.042, 'total' => 5000, 'branch' => 1,
        ]);

        $this->ids['bill'] = $this->numbered('tbl_bill', [
            'billtype' => 1, 'billrefnumber' => 'FT-BILL', 'date' => $date, 'party' => $a, 'currency' => 1,
            'total' => 1111.11, 'totalmaking' => 222.22, 'totalpweight' => 9.871, 'branch' => 1, 'creator' => $me,
        ]);
        DB::table('tbl_bill_details')->insert([
            'bill_id' => $this->ids['bill'], 'item_id' => $item, 'description' => 'Chain', 'gweight' => 10.776, 'pweight' => 9.871, 'branch' => 1,
        ]);
        // a barcoded piece of that bill, 9.871 g gross
        $this->ids['piece'] = (int) DB::table('tbl_item_barcode')->insertGetId([
            'in_type' => 1, 'in_ref_id' => $this->ids['bill'], 'item_id' => $item, 'barcode' => 'FT'.random_int(100000, 999999),
            'description' => 'Chain', 'gweight' => 9.871, 'gweighttag' => 9.9, 'pweight' => 9.042, 'branch' => 1,
            'out_type' => 0, 'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0, 'location' => 0,
        ]);

        $this->ids['payment'] = (int) DB::table('tbl_transaction_currency')->insertGetId([
            'transactionrefnumber' => 'FT-PAY', 'type' => 2, 'date' => $date, 'party' => $a, 'currency' => 1,
            'amount' => 7345.67, 'invoiceidpaid' => $this->ids['invoice'], 'branch' => 1, 'creator' => $me,
        ]);

        $account = (int) DB::table('tbl_account')->min('id');
        $this->ids['journal_in'] = (int) DB::table('tbl_journal')->insertGetId([
            'date' => $date, 'from_account' => $account, 'from_party' => 0, 'to_account' => $a, 'to_party' => 1,
            'currency' => 1, 'amount' => 250.5, 'branch' => 1, 'creator' => $me,
        ]);
        $this->ids['journal_p2p'] = (int) DB::table('tbl_journal')->insertGetId([
            'date' => $date, 'from_account' => $b, 'from_party' => 1, 'to_account' => $a, 'to_party' => 1,
            'currency' => 1, 'amount' => 75.25, 'branch' => 1, 'creator' => $me,
        ]);
        // a journal from an ACCOUNT whose id happens to equal party A's: not party A
        DB::table('tbl_journal')->insert([
            'date' => $date, 'from_account' => $a, 'from_party' => 0, 'to_account' => $account, 'to_party' => 0,
            'currency' => 1, 'amount' => 66.6, 'branch' => 1, 'creator' => $me,
        ]);

        // P2P metal: B gives A metal
        $this->ids['metal'] = (int) DB::table('tbl_transaction_metal_main')->insertGetId([
            'transactionrefnumber' => 'FT-MTL', 'type' => 1, 'date' => $date, 'party' => $b, 'to_party' => $a, 'branch' => 1, 'creator' => $me,
        ]);
        DB::table('tbl_transaction_metal')->insert([
            'transaction_metal_id' => $this->ids['metal'], 'type' => 1, 'date' => $date, 'party' => $b, 'to_party' => $a,
            'item_id' => $item, 'gweight' => 3.333, 'pweight' => 3.053, 'branch' => 1,
        ]);

        // a cheque whose header names nobody; one line is for party A
        $this->ids['cheque'] = (int) DB::table('tbl_expense_main')->insertGetId([
            'date' => $date, 'party' => 0, 'currency' => 1, 'total' => 99.99, 'branch' => 1, 'creator' => $me,
        ]);
        DB::table('tbl_expense')->insert(['expense_id' => $this->ids['cheque'], 'date' => $date, 'party' => $a, 'currency' => 1, 'total' => 99.99]);

        $this->ids['loan'] = (int) DB::table('tbl_loan')->insertGetId([
            'loanrefnumber' => 'FT-LOAN', 'party' => $a, 'date' => $date, 'amount' => 1000, 'gweight' => 20, 'creator' => $me,
        ]);
        $this->ids['repayment'] = (int) DB::table('tbl_loan_repayment')->insertGetId(['loan_id' => $this->ids['loan'], 'amount' => 123.45, 'date' => $date, 'creator' => $me]);

        $scheme = (int) DB::table('tbl_scheme')->insertGetId(['date' => $date, 'name' => 'FT Scheme', 'amount' => 500, 'branch' => 1, 'creator' => $me]);
        $this->ids['scheme'] = $scheme;
        $this->ids['member'] = (int) DB::table('tbl_scheme_details')->insertGetId(['scheme_id' => $scheme, 'count_id' => 7, 'party' => $a, 'status' => 0]);

        $this->ids['order'] = (int) DB::table('tbl_order')->insertGetId(['date' => $date, 'party' => $a, 'details' => 'Ring size 7', 'status' => 0, 'branch' => 1, 'creator' => $me]);

        $this->ids['fixing'] = (int) DB::table('tbl_fix_metal')->insertGetId([
            'fixingrefnumber' => 'FT-FIX', 'type' => 1, 'date' => $date, 'party' => $a, 'currency' => 1, 'pweight' => 50, 'amount' => 31337.31,
            'invoice_id' => $this->ids['invoice'], 'branch' => 1, 'creator' => $me,
        ]);

        // party B's own invoice: never in A's history
        $this->ids['invoice_b'] = $this->numbered('tbl_invoice', [
            'invoicetype' => 1, 'invoicerefnumber' => 'FT-INV-B', 'date' => $date, 'party' => $b, 'currency' => 1,
            'total' => 7345.68, 'branch' => 1, 'creator' => $me,
        ]);
    }

    protected function search(array $input): array
    {
        $criteria = TransactionSearch::criteria($input);

        return app(TransactionSearch::class)->search($criteria) + ['criteria' => $criteria];
    }

    /** @return array<int, string> "src-doc" keys of the rows */
    protected function keys(array $result): array
    {
        return array_map(fn ($row) => $row->src.'-'.$row->doc_id, $result['rows']);
    }

    protected function presented(array $result): array
    {
        return app(TransactionSearch::class)->present($result['rows']);
    }

    // ------------------------------------------------------------------ party history

    public function test_a_party_history_covers_every_table_naming_the_party(): void
    {
        $this->world();
        $i = $this->ids;

        $keys = $this->keys($this->search(['party' => $i['a']]));

        foreach ([
            'invoice-'.$i['invoice'], 'bill-'.$i['bill'], 'currency_txn-'.$i['payment'],
            'journal-'.$i['journal_in'], 'journal-'.$i['journal_p2p'], 'metal_txn-'.$i['metal'], 'cheque-'.$i['cheque'],
            'loan-'.$i['loan'], 'loan_repayment-'.$i['repayment'], 'scheme_member-'.$i['member'], 'order-'.$i['order'],
            'fixing-'.$i['fixing'],
        ] as $expected) {
            $this->assertContains($expected, $keys);
        }

        $this->assertNotContains('invoice-'.$i['invoice_b'], $keys);
        // a journal from an account whose id equals the party id is not the party's
        $this->assertCount(2, array_filter($keys, fn ($k) => str_starts_with($k, 'journal-')));
        // the pieces of a bill are not listed one by one in a party history
        $this->assertNotContains('barcode-'.$i['piece'], $keys);
        // a party alone looks over all dates
        $this->assertSame('all', $this->search(['party' => $i['a']])['criteria']['period']);
    }

    public function test_the_rows_name_both_sides_and_link_the_parent_document(): void
    {
        $this->world();
        $i = $this->ids;

        $rows = $this->presented($this->search(['party' => $i['a']]));

        $p2p = $rows['metal_txn-'.$i['metal']];
        $this->assertSame('Metal · P2P', $p2p['type']);
        $this->assertStringContainsString('FT Beta', explode(' → ', $p2p['party'])[0]);
        $this->assertStringContainsString('FT Alpha', explode(' → ', $p2p['party'])[1]);

        $journal = $rows['journal-'.$i['journal_p2p']];
        $this->assertStringContainsString(' → ', $journal['party']);

        $this->assertSame('Invoice · Fix', $rows['invoice-'.$i['invoice']]['type']);
        $this->assertSame('Total 7,345.67 AED', $rows['invoice-'.$i['invoice']]['figure']);
        $this->assertSame('for Invoice #'.$i['invoice'], $rows['currency_txn-'.$i['payment']]['note']);
        // the cheque names party A on its line only
        $this->assertStringContainsString('FT Alpha', $rows['cheque-'.$i['cheque']]['party']);
        $this->assertSame('Fixing · Sell', $rows['fixing-'.$i['fixing']]['type']);

        $repayment = $rows['loan_repayment-'.$i['repayment']];
        $this->assertSame(url('/viewloanrepayments?id='.$i['loan']), TransactionSearch::classicUrl($repayment));
        $this->assertSame(url('/schemeparticipantdetail?id='.$i['scheme'].'&party='.$i['a'].'&participant='.$i['member']), TransactionSearch::classicUrl($rows['scheme_member-'.$i['member']]));
        $this->assertSame('Participant #7', $rows['scheme_member-'.$i['member']]['document']);
    }

    // ------------------------------------------------------------------ amounts

    public function test_an_amount_finds_every_document_printing_it(): void
    {
        $this->world();
        $i = $this->ids;

        $result = $this->search(['amount' => '7,345.67', 'period' => 'all']);
        $keys = $this->keys($result);

        $this->assertContains('invoice-'.$i['invoice'], $keys);
        $this->assertContains('currency_txn-'.$i['payment'], $keys);
        $this->assertNotContains('invoice-'.$i['invoice_b'], $keys, '7345.68 is not 7345.67');

        $this->assertStringContainsString('Total 7,345.67 AED', $this->presented($result)['invoice-'.$i['invoice']]['matched']);
    }

    public function test_line_fields_report_their_document_once(): void
    {
        $this->world();
        $i = $this->ids;

        $result = $this->search(['amount' => '5000', 'period' => 'all']);
        $keys = $this->keys($result);

        $this->assertContains('invoice-'.$i['invoice'], $keys);
        $this->assertSame(1, count(array_keys($keys, 'invoice-'.$i['invoice'])));
        $this->assertSame('Line Total 5,000.00 AED', $this->presented($result)['invoice-'.$i['invoice']]['matched']);

        // a line of a cheque, a loan repayment (FLOAT column)
        $this->assertContains('cheque-'.$i['cheque'], $this->keys($this->search(['amount' => '99.99', 'period' => 'all'])));
        $this->assertContains('loan_repayment-'.$i['repayment'], $this->keys($this->search(['amount' => '123.45', 'period' => 'all'])));
    }

    public function test_an_amount_matches_what_prints_and_the_margin_widens_it(): void
    {
        $this->world();
        $me = (int) $this->admin->userid;

        $printsSame = (int) DB::table('tbl_journal')->insertGetId(['date' => date('Y-m-d'), 'currency' => 1, 'amount' => 4321.065, 'branch' => 1, 'creator' => $me]);
        $printsNext = (int) DB::table('tbl_journal')->insertGetId(['date' => date('Y-m-d'), 'currency' => 1, 'amount' => 4321.075, 'branch' => 1, 'creator' => $me]);

        $keys = $this->keys($this->search(['amount' => '4321.07', 'period' => 'all']));
        $this->assertContains('journal-'.$printsSame, $keys, '4321.065 prints 4,321.07');
        $this->assertNotContains('journal-'.$printsNext, $keys, '4321.075 prints 4,321.08');

        $keys = $this->keys($this->search(['amount' => '7340', 'amount_margin' => '10', 'period' => 'all']));
        $this->assertContains('invoice-'.$this->ids['invoice'], $keys);
        $this->assertContains('invoice-'.$this->ids['invoice_b'], $keys);
    }

    public function test_the_other_sources_are_found_by_their_own_figures(): void
    {
        $a = $this->party('FT Gamma '.uniqid());
        $item = $this->item(2);
        $me = (int) $this->admin->userid;
        $date = date('Y-m-d');

        $exchange = (int) DB::table('tbl_exchange_metal')->insertGetId(['date' => $date, 'party' => $a, 'branch' => 1, 'creator' => $me]);
        DB::table('tbl_exchange_metal_details')->insert([
            ['exchange_metal_id' => $exchange, 'item_id' => $item, 'type' => 1, 'gweight' => 4.441, 'branch' => 1],
            ['exchange_metal_id' => $exchange, 'item_id' => $item, 'type' => 2, 'gweight' => 4.442, 'branch' => 1],
        ]);
        $opening = (int) DB::table('tbl_opening')->insertGetId(['date' => $date, 'totalgweight' => 4.443, 'branch' => 1, 'creator' => $me]);
        $bank = (int) DB::table('tbl_bank_transfer')->insertGetId(['date' => $date, 'amount' => 100, 'to_amount' => 4444.44, 'branch' => 1, 'creator' => $me]);
        $transfer = (int) DB::table('tbl_transfer_metal')->insertGetId(['date' => $date, 'type' => 2, 'from_branch' => 1, 'to_branch' => 2, 'gweight' => 4.444, 'creator' => $me]);
        $layaway = (int) DB::table('tbl_layaway')->insertGetId(['party' => $a, 'date' => $date, 'item_details_id' => 0, 'price' => 4445.5, 'branch' => 1, 'creator' => $me]);
        $scheme = (int) DB::table('tbl_scheme')->insertGetId(['date' => $date, 'name' => 'FT', 'amount' => 4446.46, 'branch' => 1, 'creator' => $me]);
        $position = (int) DB::table('tbl_position')->insertGetId(['type' => 1, 'party' => $a, 'reference' => 'FT-POS', 'date' => $date, 'quantity' => 1, 'total' => 4447.47]);
        $sold = (int) DB::table('tbl_sold_metal_fixing')->insertGetId(['date' => $date, 'party' => $a, 'reference' => 'FT-SF', 'quantity' => 4.448, 'amount' => 4448.48, 'branch' => 1, 'creator' => $me]);

        $find = fn (array $input) => $this->keys($this->search($input + ['period' => 'all']));

        $exchangeRows = $this->presented($this->search(['grams' => '4.441', 'period' => 'all']));
        $this->assertSame('Out G.Weight 4.441 g', $exchangeRows['exchange-'.$exchange]['matched']);
        $this->assertContains('exchange-'.$exchange, $find(['grams' => '4.442']));
        $this->assertContains('opening-'.$opening, $find(['grams' => '4.443']));
        $this->assertContains('bank_transfer-'.$bank, $find(['amount' => '4444.44']));
        $this->assertContains('metal_transfer-'.$transfer, $find(['grams' => '4.444']));
        $this->assertContains('layaway-'.$layaway, $find(['amount' => '4445.50']));
        $this->assertContains('scheme-'.$scheme, $find(['amount' => '4446.46']));
        $this->assertContains('position-'.$position, $find(['amount' => '4447.47']));
        // Sales Fixing switched off 2026-12-05 (user request): Find Transactions no longer searches sales fixings — un-comment to bring it back
        // $this->assertContains('sold_fixing-'.$sold, $find(['amount' => '4448.48']));
        // $this->assertContains('sold_fixing-'.$sold, $find(['grams' => '4.448']));
        $this->assertNotContains('sold_fixing-'.$sold, $find(['amount' => '4448.48']));

        // and the party ones in the party's history
        $history = $find(['party' => $a]);
        // // Sales Fixing switched off 2026-12-05 (user request): Find Transactions no longer searches sales fixings — un-comment to bring it back
        // foreach (['exchange-'.$exchange, 'layaway-'.$layaway, 'position-'.$position, 'sold_fixing-'.$sold] as $key) {
        foreach (['exchange-'.$exchange, 'layaway-'.$layaway, 'position-'.$position] as $key) {
            $this->assertContains($key, $history);
        }
    }

    public function test_bad_or_empty_input_does_not_search(): void
    {
        foreach ([['amount' => '0'], ['amount' => '-5'], ['amount' => 'abc'], ['grams' => '0']] as $input) {
            $criteria = TransactionSearch::criteria($input);
            $this->assertFalse($criteria['ready'], json_encode($input));
            $this->assertNotEmpty($criteria['errors'], json_encode($input));
        }

        $criteria = TransactionSearch::criteria([]);
        $this->assertFalse($criteria['ready']);
        $this->assertSame([], $criteria['errors']);
        $this->assertSame([], app(TransactionSearch::class)->search($criteria)['rows']);

        // a figure alone is searched in this year
        $this->assertSame('this_year', TransactionSearch::criteria(['amount' => '10'])['period']);
    }

    // ------------------------------------------------------------------ grams

    public function test_grams_look_at_gross_pure_or_both(): void
    {
        $this->world();
        $i = $this->ids;

        $both = $this->keys($this->search(['grams' => '9.871', 'period' => 'all']));
        $this->assertContains('invoice-'.$i['invoice'], $both);   // line G.Weight
        $this->assertContains('bill-'.$i['bill'], $both);         // line + total P.Weight
        $this->assertContains('barcode-'.$i['piece'], $both);     // the piece, 9.871 g gross

        $gross = $this->keys($this->search(['grams' => '9.871', 'kind' => 'gross', 'period' => 'all']));
        $this->assertContains('invoice-'.$i['invoice'], $gross);
        $this->assertNotContains('bill-'.$i['bill'], $gross);

        $pure = $this->keys($this->search(['grams' => '9.871', 'kind' => 'pure', 'period' => 'all']));
        $this->assertContains('bill-'.$i['bill'], $pure);
        $this->assertNotContains('invoice-'.$i['invoice'], $pure);
        $this->assertNotContains('barcode-'.$i['piece'], $pure);

        $this->assertContains('metal_txn-'.$i['metal'], $this->keys($this->search(['grams' => '3.333', 'period' => 'all'])));
    }

    public function test_an_amount_and_grams_need_the_same_document(): void
    {
        $this->world();
        $i = $this->ids;

        $keys = $this->keys($this->search(['amount' => '7345.67', 'grams' => '9.871', 'period' => 'all']));

        $this->assertContains('invoice-'.$i['invoice'], $keys);
        $this->assertNotContains('currency_txn-'.$i['payment'], $keys, 'no weight on a payment');
        $this->assertNotContains('bill-'.$i['bill'], $keys, 'no 7345.67 on the bill');

        // with a party as well
        $this->assertSame(['invoice-'.$i['invoice']], $this->keys($this->search(['party' => $i['a'], 'amount' => '7345.67', 'grams' => '9.871', 'period' => 'all'])));
    }

    public function test_the_type_filter_and_the_date_range(): void
    {
        $this->world();
        $i = $this->ids;

        $keys = $this->keys($this->search(['party' => $i['a'], 'types' => ['invoice', 'nonsense']]));
        $this->assertSame(['invoice-'.$i['invoice']], $keys);

        $this->assertSame([], $this->keys($this->search(['party' => $i['a'], 'period' => 'custom', 'fromdate' => '01/01/2001', 'todate' => '31/12/2001'])));
    }

    // ------------------------------------------------------------------ visibility

    public function test_a_branch_user_sees_only_their_branch_and_parties(): void
    {
        $this->world();
        $i = $this->ids;

        $user = User::query()->where('role', 1)->firstOrFail();
        $user->branch = 2;
        $this->actingAs($user);

        $criteria = TransactionSearch::criteria(['party' => $i['a']]);
        $this->assertFalse($criteria['ready']);
        $this->assertContains('That party is not in your branch.', $criteria['errors']);

        $keys = $this->keys($this->search(['amount' => '7345.67', 'period' => 'all']));
        $this->assertNotContains('invoice-'.$i['invoice'], $keys);
        $this->assertNotContains('currency_txn-'.$i['payment'], $keys);
    }

    public function test_a_role_sees_only_its_types_and_its_own_invoices(): void
    {
        $this->world();
        $i = $this->ids;
        $me = (int) $this->admin->userid;

        $role = (int) DB::table('tbl_role')->insertGetId([
            'name' => 'FT clerk', 'allowedurls' => 'viewparties.php,viewinvoices.php,viewinvoice.php,viewsalesreturns.php,viewsalesreturn.php',
        ]);
        $clerkId = (int) DB::table('tbl_user')->insertGetId([
            'username' => 'FT Clerk', 'useremail' => 'ft.clerk.'.uniqid().'@example.com', 'password' => bcrypt('x'), 'branch' => 1, 'role' => $role,
        ]);
        $clerk = User::query()->findOrFail($clerkId);

        $own = $this->numbered('tbl_invoice', ['invoicetype' => 2, 'date' => date('Y-m-d'), 'party' => $i['a'], 'currency' => 1, 'total' => 10, 'branch' => 1, 'creator' => $clerkId]);
        $return = (int) DB::table('tbl_sales_return')->insertGetId(['date' => date('Y-m-d'), 'party' => $i['a'], 'currency' => 1, 'total' => 20, 'branch' => 1, 'creator' => $me]);

        $this->actingAs($clerk);
        $keys = $this->keys($this->search(['party' => $i['a']]));

        $this->assertContains('invoice-'.$own, $keys);
        $this->assertNotContains('invoice-'.$i['invoice'], $keys, 'another user\'s invoice');
        $this->assertContains('sales_return-'.$return, $keys, 'returns are not limited to their creator');
        $this->assertNotContains('currency_txn-'.$i['payment'], $keys, 'no currency transaction permission');
        $this->assertNotContains('bill-'.$i['bill'], $keys, 'no bill permission');
        $this->assertSame(['invoice' => 'Invoice', 'sales_return' => 'Sales Return'], TransactionSearch::types());
    }

    // ------------------------------------------------------------------ pages

    public function test_both_pages_list_the_history_and_the_party_lists_link_to_it(): void
    {
        $this->world();
        $i = $this->ids;

        $this->get('/transactionsearch?party='.$i['a'])
            ->assertOk()
            ->assertSee('FT-INV')
            ->assertSee(url('/viewinvoice?id='.$i['invoice']), false)
            ->assertSee('Scheme Participant')
            ->assertSee('Party Statement')
            ->assertDontSee('FT-INV-B');

        $this->get('/transactionsearch?amount=7%2C345.67&period=all')
            ->assertOk()
            ->assertSee('Total 7,345.67 AED')
            ->assertSee('FT-PAY');

        $this->get('/transactionsearch?amount=abc')->assertOk()->assertSee('Amount must be a number above 0.');
        $this->get('/transactionsearch')->assertOk()->assertSee('Choose a party, or enter an amount or grams');

        $this->get(FindTransactions::getUrl(['party' => $i['a']]))
            ->assertOk()
            ->assertSee('FT-INV')
            ->assertSee('Scheme Participant')
            ->assertSee(e(FindTransactions::documentUrl(['src' => 'invoice', 'doc_id' => $i['invoice'], 'link_id' => $i['invoice']])), false);

        $this->get('/viewparties')->assertOk()->assertSee(url('/transactionsearch?party='.$i['a']), false);
        // the Filament list is sorted by id and paged: the first party has its History action on page 1
        $first = (int) DB::table('tbl_party')->min('id');
        $this->get(PartyResource::getUrl('index'))->assertOk()->assertSee(e(FindTransactions::getUrl(['party' => $first])), false);
        $this->get('/partystatement?id='.$i['a'])->assertOk()->assertSee(url('/transactionsearch?party='.$i['a']), false);
    }

    /** Transaction Search sits in the Report Center (Accountant), Barcode Search with the barcodes (Inventory Center). */
    public function test_the_searches_sit_in_the_report_and_inventory_centers(): void
    {
        $html = $this->get('/viewparties')->assertOk()->getContent();

        // classic: each link between its center's header and the next one
        foreach (['/transactionsearch' => ['reports', 'vat'], '/barcodehistory' => ['inventory', 'metal']] as $link => [$center, $next]) {
            $at = strpos($html, 'href="'.url($link).'"');
            $this->assertNotFalse($at, $link.' is missing from the sidebar');
            $this->assertGreaterThan(strpos($html, 'data-section="'.$center.'"'), $at, $link.' left its center');
            $this->assertLessThan(strpos($html, 'data-section="'.$next.'"'), $at, $link.' left its center');
        }

        // Filament: the same groups
        $this->assertSame('Accountant', FindTransactions::getNavigationGroup());
        $this->assertSame('Metal Barcodes', BarcodeHistory::getNavigationGroup());
        $this->assertSame('reports', AdminPanelProvider::centerOf('Accountant'));
        $this->assertSame('inventory', AdminPanelProvider::centerOf('Metal Barcodes'));

        $this->get(FindTransactions::getUrl())
            ->assertOk()
            ->assertSee('Transaction Search')
            ->assertSee('Barcode Search')
            ->assertSee(BarcodeHistory::getUrl(), false);
    }

    public function test_a_role_without_the_parties_page_is_turned_away(): void
    {
        $role = (int) DB::table('tbl_role')->insertGetId(['name' => 'FT none', 'allowedurls' => 'viewinvoices.php']);
        $userId = (int) DB::table('tbl_user')->insertGetId([
            'username' => 'FT None', 'useremail' => 'ft.none.'.uniqid().'@example.com', 'password' => bcrypt('x'), 'branch' => 1, 'role' => $role,
        ]);
        $this->actingAs(User::query()->findOrFail($userId));

        $this->get('/transactionsearch')->assertRedirect('/');
        $this->get(FindTransactions::getUrl())->assertForbidden();
    }
}
