<?php

namespace Tests\Feature;

use App\Filament\Pages\Openings\OpeningBalances as OpeningBalancesPage;
use App\Models\Party;
use App\Models\PartyType;
use App\Models\User;
use App\Services\OpeningImport\ImportPlanner;
use App\Services\OpeningImport\PartyImporter;
use App\Services\OpeningImport\TrialBalanceReport;
use App\Services\OpeningImport\VerificationFailed;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * ej:opening-import's write side (App\Services\OpeningImport\PartyImporter) on a small synthetic trial
 * balance: parties and their openings are what Openings > Opening Balances posts, the party types and a
 * missing metal type are created (and the metal traded by the branch), names already in the branch are
 * refused, --undo removes exactly the batch (refused once a party is on a document), and the read-back
 * verification catches a difference.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/PartyOpeningImportTest.php
 */
class PartyOpeningImportTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $shareholder;

    private string $metal;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        PartyType::flush();
        Metal::flush();
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'Import Test Branch']);
        Party::ensureShareholders();
        $this->shareholder = (int) Party::defaultShareholder($this->branch);
        // a metal this database certainly has no type for: the import must create it
        $this->metal = 'Zinc'.$this->branch;

        $admin = User::query()->where('role', 1)->where('deleted', 0)->firstOrFail();
        $admin->branch = 0;
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();
        PartyType::flush();
        LegacyAccess::flush();

        parent::tearDown();
    }

    /** A balanced old-system trial balance: two customers, a supplier, a PDC account and the owner. */
    private function report(): TrialBalanceReport
    {
        $leaf = fn (string $code, string $name, array $f) => [0 => $code, 1 => $name, 5 => 'AED'] + $f;
        $rows = [
            [3 => 'IMPORT TEST LLC'],
            [3 => 'As on Date:01/12/2026'],
            [4 => 'With Zero Balance :Yes'],
            [0 => 'Code', 1 => 'Description'],
            [7 => 'Debit', 8 => 'Credit'],
            [0 => 'AST', 1 => 'ASSETS'],
            [0 => '140000', 1 => 'ACCOUNT RECEIVABLES'],
            $leaf('C1', 'IMPORT CUST ONE', [7 => 1500, 9 => 20]),
            $leaf('X/.,2', 'IMPORT CUST TWO', [8 => 300, 12 => 5]),
            [1 => 'Total ACCOUNT RECEIVABLES', 7 => 1500, 8 => 300, 9 => 20, 12 => 5],
            [1 => 'Total ASSETS', 7 => 1500, 8 => 300, 9 => 20, 12 => 5],
            [0 => 'LIA', 1 => 'LIABILITIES'],
            [0 => '210000', 1 => 'ACCOUNT PAYABLES'],
            $leaf('S1', 'IMPORT SUPPLIER', [8 => 1000, 10 => 30]),
            $leaf('210900', 'POST DATED CHEQUES ISSUED', [8 => 200]),
            [1 => 'Total ACCOUNT PAYABLES', 8 => 1200, 10 => 30],
            [1 => 'Total LIABILITIES', 8 => 1200, 10 => 30],
            [0 => 'CAP', 1 => 'CAPITAL'],
            $leaf('OWN1', 'OWNER CURRENT A/C', [9 => 10, 11 => 5]),
            [1 => 'Total CAPITAL', 9 => 10, 11 => 5],
            [1 => 'Total', 7 => 1500, 8 => -1500, 9 => 30, 10 => -30, 11 => 5, 12 => -5],
        ];

        $metalKey = strtolower($this->metal);

        return (new TrialBalanceReport(TrialBalanceReport::DEFAULT_COLUMNS, [
            'aed' => [7, 8, 2], 'gold' => [9, 10, 3], $metalKey => [11, 12, 3],
        ]))->parse(array_combine(range(1, count($rows)), $rows));
    }

    private function plan(): array
    {
        return (new ImportPlanner($this->report(), null, [
            'branch' => $this->branch,
            'from_party' => $this->shareholder,
            'metal_types' => DB::table('tbl_metal_type')->pluck('id', 'name')->map(fn ($id) => (int) $id)->all(),
            'party_types' => DB::table('tbl_party_type')->pluck('id', 'name')->map(fn ($id) => (int) $id)->all(),
            'type_names' => ['customer' => 'Customers '.$this->branch, 'supplier' => 'Suppliers '.$this->branch],
        ]))->plan();
    }

    private function importer(?array $plan = null, array $options = []): PartyImporter
    {
        return new PartyImporter($plan ?? $this->plan(), $options + [
            'branch' => $this->branch, 'date' => '2026-12-01', 'batch' => 'OBI-TEST-'.$this->branch,
        ]);
    }

    private function partyNamed(string $name): object
    {
        return DB::table('tbl_party')->where('branch', $this->branch)->where('party_name', $name)->first();
    }

    public function test_the_import_writes_what_opening_balances_posts_and_creates_types_and_the_metal(): void
    {
        $importer = $this->importer();
        $verify = DB::transaction(fn () => $importer->run());

        $this->assertTrue($verify['ok'], implode(' ', $verify['mismatches']));
        $this->assertCount(3, $importer->created, 'two customers and the supplier; the PDC is an account');
        $this->assertSame(['dr' => 1500.0, 'cr' => 1300.0], $verify['app']['aed']);

        // party types and the new metal type, traded by the branch
        $customers = (int) DB::table('tbl_party_type')->where('name', 'Customers '.$this->branch)->value('id');
        $this->assertGreaterThan(0, $customers);
        $this->assertSame(0, (int) DB::table('tbl_party_type')->where('id', $customers)->value('is_partner'));
        $metal = DB::table('tbl_metal_type')->where('name', $this->metal)->first();
        $this->assertNotNull($metal);
        $this->assertSame(0.0, (float) $metal->rate);
        $this->assertEqualsCanonicalizing([Metal::GOLD, (int) $metal->id],
            DB::table('tbl_branch_metal_type')->where('branch_id', $this->branch)->pluck('metal_type_id')->map(fn ($id) => (int) $id)->all());

        $two = $this->partyNamed('IMPORT CUST TWO');
        $this->assertSame($customers, (int) $two->type);
        $this->assertStringContainsString('Code: IMPORT001', $two->description, 'the garbled code is replaced …');
        $this->assertStringContainsString('X/.,2', $two->description, '… and the old one kept');
        $this->assertStringContainsString(PartyImporter::tag('OBI-TEST-'.$this->branch), $two->description);
        $this->assertSame('2026-12-01', (string) $two->opening_edit_date);

        // the same opening typed on Opening Balances' Parties tab for a twin party
        $twin = $this->row('tbl_party', ['party_name' => 'PAGE TWIN', 'contact_number' => 'IMP-TWIN', 'type' => $customers, 'currency' => (int) $two->currency, 'branch' => $this->branch]);
        Livewire::test(OpeningBalancesPage::class, ['branch' => $this->branch])
            ->set('partyInputs.'.$twin, ['credit' => '300', 'metal_credit' => '5', 'metal_type' => (string) $metal->id])
            ->callAction('post', [], ['tab' => 'parties'])
            ->assertHasNoActionErrors();
        $page = DB::table('tbl_party')->where('id', $twin)->first();

        foreach (['currency', 'currency_opening_balance', 'currency_opening_creditdebit', 'metal_opening_balance', 'metal_opening_creditdebit', 'metal_opening_metal_type_id', 'opening_from_party', 'opening_editor'] as $column) {
            $this->assertEquals($page->{$column}, $two->{$column}, $column);
        }
        $this->assertSame($this->shareholder, (int) $two->opening_from_party);
        $this->assertSame(1, DB::table('tbl_party_opening_audit')->where('party_id', $two->id)->where('action', 'Edited')->count(), 'one audit row, as the page writes');
    }

    public function test_names_already_in_the_branch_are_refused_unless_skipped(): void
    {
        $this->row('tbl_party', ['party_name' => 'Import Supplier', 'contact_number' => 'IMP-OLD', 'type' => PartyType::BUSINESS, 'currency' => 1, 'branch' => $this->branch]);

        $refused = $this->importer();
        $this->assertNotEmpty(array_filter($refused->problems(), fn ($p) => str_contains($p, 'IMPORT SUPPLIER')));
        $this->expectExceptionMessage('already exist');
        try {
            $refused->run();
        } finally {
            $this->assertSame(0, DB::table('tbl_party')->where('description', 'like', '%OBI-TEST-%')->count());

            $skipping = $this->importer(null, ['skip_existing' => true]);
            DB::transaction(fn () => $skipping->run());
            $this->assertCount(2, $skipping->created);
            $this->assertSame(['IMPORT SUPPLIER'], $skipping->skipped);
        }
    }

    public function test_undo_removes_exactly_the_batch_and_is_refused_once_a_party_is_on_a_document(): void
    {
        $other = $this->row('tbl_party', ['party_name' => 'NOT IMPORTED', 'contact_number' => 'IMP-OTHER', 'type' => PartyType::BUSINESS, 'currency' => 1, 'branch' => $this->branch]);
        DB::transaction(fn () => $this->importer()->run());
        $batch = 'OBI-TEST-'.$this->branch;
        $one = (int) $this->partyNamed('IMPORT CUST ONE')->id;

        $receipt = $this->row('tbl_transaction_currency', ['type' => 2, 'party' => $one, 'amount' => 10, 'date' => '2026-12-02', 'branch' => $this->branch]);
        $result = PartyImporter::undo($batch);
        $this->assertSame(0, $result['deleted']);
        $this->assertNotEmpty($result['refused']);
        $this->assertSame(3, DB::table('tbl_party')->where('description', 'like', '%'.$batch.'%')->count(), 'nothing deleted');

        DB::table('tbl_transaction_currency')->where('id', $receipt)->delete();
        $result = PartyImporter::undo($batch);
        $this->assertSame(3, $result['deleted']);
        $this->assertSame(0, DB::table('tbl_party')->where('description', 'like', '%'.$batch.'%')->count());
        $this->assertTrue(DB::table('tbl_party')->where('id', $other)->exists(), 'a party outside the batch stays');
        $this->assertTrue(DB::table('tbl_party')->where('id', $this->shareholder)->exists());
        $this->assertSame(2, DB::table('tbl_party_opening_audit')->where('party_id', $one)->count(), 'posted, then set to zero');
    }

    public function test_the_verification_catches_a_difference_and_rolls_the_import_back(): void
    {
        // a plan whose file figure no longer matches the opening it posts
        $plan = $this->plan();
        $plan['parties'][0]['aed'] += 1;

        try {
            DB::transaction(fn () => $this->importer($plan)->run());
            $this->fail('The difference was not caught.');
        } catch (VerificationFailed $e) {
            $this->assertFalse($e->verify['ok']);
            $this->assertNotEmpty(array_filter($e->verify['mismatches'], fn ($m) => str_contains($m, $plan['parties'][0]['name'])));
        }
        $this->assertSame(0, DB::table('tbl_party')->where('description', 'like', '%OBI-TEST-%')->count(), 'rolled back');

        // and on the site itself: a party changed after the import reads back different
        $importer = $this->importer();
        DB::transaction(fn () => $importer->run());
        DB::table('tbl_party')->where('id', $this->partyNamed('IMPORT SUPPLIER')->id)->update(['metal_opening_balance' => 31]);
        BalanceCache::flush();
        $verify = $importer->verify();
        $this->assertFalse($verify['ok']);
        $this->assertNotEmpty(array_filter($verify['mismatches'], fn ($m) => str_contains($m, 'IMPORT SUPPLIER')));
    }
}
