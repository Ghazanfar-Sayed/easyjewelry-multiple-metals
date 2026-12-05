<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\AccountStatement;
use App\Models\User;
use App\Support\BalanceCache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Account Statement "Party Name / Account Name" column (2026-12-05), after Type, in both UIs: the party
 * of a row when it has one, otherwise the account on the other side (AccountStatement::counterparty()).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/AccountStatementNameColumnTest.php
 */
class AccountStatementNameColumnTest extends TestCase
{
    use InsertsLegacyRows;

    private const DAY = '2026-02-10';

    private int $branch;

    private int $bank;

    /** @var array<string, int> doc id per row kind */
    private array $doc = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->actingAs(User::where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());

        $this->branch = $this->row('tbl_branch', ['name' => 'ASN Branch']);
        $party = $this->row('tbl_party', ['party_name' => 'ASN Customer', 'contact_number' => 'ASN-'.uniqid(), 'branch' => $this->branch, 'currency' => 1, 'type' => 1]);
        $this->bank = $this->row('tbl_account', ['name' => 'ASN Bank', 'branch' => $this->branch, 'currency' => 1, 'type' => 1]);
        $otherBank = $this->row('tbl_account', ['name' => 'ASN Other Bank', 'branch' => $this->branch, 'currency' => 1, 'type' => 1]);
        $rent = $this->row('tbl_account', ['name' => 'ASN Rent', 'branch' => $this->branch, 'currency' => 1, 'type' => 2]);
        $base = ['branch' => $this->branch, 'currency' => 1, 'date' => self::DAY];

        $this->doc['receive'] = $this->row('tbl_transaction_currency', $base + ['bank_account' => $this->bank, 'party' => $party, 'type' => 2, 'amount' => 100, 'created_at' => self::DAY.' 09:00:00']);
        $this->doc['transfer'] = $this->row('tbl_bank_transfer', ['branch' => $this->branch, 'date' => self::DAY] + ['from_bank_account' => $this->bank, 'to_bank_account' => $otherBank, 'amount' => 10, 'to_amount' => 10, 'exchangerate' => 1, 'created_at' => self::DAY.' 10:00:00']);
        $this->doc['journal'] = $this->row('tbl_journal', $base + ['from_account' => $this->bank, 'from_party' => 0, 'to_account' => $rent, 'to_party' => 0, 'amount' => 7, 'exchangerate' => 1, 'created_at' => self::DAY.' 11:00:00']);
        // a cheque paid to the party (its name wins over the expense account) and one with no party
        $paid = $this->row('tbl_expense_main', $base + ['exchangerate' => 1, 'total' => 5, 'subtotal' => 5, 'created_at' => self::DAY.' 12:00:00']);
        $this->row('tbl_expense', ['currency' => 1, 'date' => self::DAY] + ['expense_id' => $paid, 'bank_account' => $this->bank, 'expense_account' => $rent, 'party' => $party, 'total' => 5, 'subtotal' => 5]);
        $this->doc['cheque_party'] = $paid;
        $plain = $this->row('tbl_expense_main', $base + ['exchangerate' => 1, 'total' => 3, 'subtotal' => 3, 'created_at' => self::DAY.' 13:00:00']);
        $this->row('tbl_expense', ['currency' => 1, 'date' => self::DAY] + ['expense_id' => $plain, 'bank_account' => $this->bank, 'expense_account' => $rent, 'party' => 0, 'total' => 3, 'subtotal' => 3]);
        $this->doc['cheque_plain'] = $plain;
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    /** @return array<int, string> doc id => name, in report order (the opening row left out) */
    private static function names(array $rows, string $idKey): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row[$idKey]] = trim((string) $row['name']);
        }

        return $out;
    }

    public function test_each_row_names_the_party_or_the_other_account_in_both_uis(): void
    {
        $customer = trim(fetchpartyname(DB::table('tbl_transaction_currency')->where('id', $this->doc['receive'])->value('party')));
        $expected = [
            $this->doc['receive'] => $customer,
            $this->doc['transfer'] => 'ASN Other Bank',
            $this->doc['journal'] => 'ASN Rent',
            $this->doc['cheque_party'] => $customer,
            $this->doc['cheque_plain'] => 'ASN Rent',
        ];

        $statement = AccountStatement::build($this->bank, self::DAY, self::DAY);
        $this->assertSame('-', $statement['rows'][0]['name']); // opening balance
        $this->assertSame($expected, self::names(array_slice($statement['rows'], 1), 'doc_id'));

        $response = $this->get('/accountstatement?fromdate=10/02/2026&todate=10/02/2026&id='.$this->bank)->assertOk();
        $this->assertSame($expected, self::names($response->viewData('rows'), 'id'));
        $response->assertSeeInOrder(['<th>Type</th>', '<th>Party Name / Account Name</th>', '<th>ID</th>'], false)
            ->assertSee('ASN Other Bank')
            ->assertSee('exportOptions: {columns: [0,1,2,3,4,5,6,7]}', false);
    }

    public function test_the_panel_table_shows_the_column_after_type(): void
    {
        $this->get('/admin/reports/account-statement?account='.$this->bank)
            ->assertOk()
            ->assertSeeInOrder(['Type', 'Party Name / Account Name', 'ID'])
            ->assertSee('ASN Rent');
    }
}
