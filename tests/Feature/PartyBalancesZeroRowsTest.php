<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyBalances;
use App\Models\PartyType;
use App\Models\User;
use App\Support\BalanceCache;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Party Balances lists nothing that reads zero: no party with both balances at zero. "Show zero" still
 * brings them all back. No party type prints a TOTAL row (the user's request): only the overall total
 * closes the table, holding every party — the hidden zero ones too — in both UIs.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PartyBalancesZeroRowsTest.php
 */
class PartyBalancesZeroRowsTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    /** A party's number is unique within its branch. */
    private int $phone = 30000;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        // Housekeeping deletes branches beyond the licence limit after every request
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'Zero Rows Branch']);

        // types are ordered by id: a type of zeros between others, and one at the very end
        $this->party('Zero Party', $this->type('Zero Type Test'));
        $live = $this->type('Live Type Test');
        $this->party('Metal Party', $live, metal: 5);
        $this->party('Money Party', $live, money: 100);
        $this->party('Quiet Party', $live);
        $even = $this->type('Even Type Test');
        $this->party('Debit Party', $even, money: 100);
        $this->party('Credit Party', $even, money: -100);
        $this->party('Last Zero Party', $this->type('Last Type Test'));
        PartyType::flush();

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        PartyType::flush();

        parent::tearDown();
    }

    private function type(string $name): int
    {
        return $this->row('tbl_party_type', ['name' => $name]);
    }

    private function party(string $name, int $type, float $metal = 0, float $money = 0): void
    {
        $this->row('tbl_party', [
            'party_name' => $name, 'type' => $type, 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '05012'.++$this->phone,
            'metal_opening_balance' => abs($metal), 'metal_opening_creditdebit' => $metal < 0 ? 0 : 1,
            'currency_opening_balance' => abs($money), 'currency_opening_creditdebit' => $money < 0 ? 0 : 1,
        ]);
    }

    /** @return array{parties: list<string>, totals: list<string>} what the Filament page lists (totals: the name of every total row) */
    private function filament(bool $showzero): array
    {
        $rows = collect(PartyBalances::rows(null, $showzero));

        return [
            'parties' => $rows->filter(fn ($r) => isset($r['_id']))->map(fn ($r) => strip_tags($r['name']))->values()->all(),
            'totals' => $rows->filter(fn ($r) => ! isset($r['_id']))->map(fn ($r) => strip_tags($r['name']))->values()->all(),
        ];
    }

    /** @return array{parties: list<string>, totals: list<string>} what the Classic page lists (totals: every row not a party's) */
    private function classic(string $url): array
    {
        $rows = collect($this->get($url)->assertOk()->viewData('rows'));

        return [
            'parties' => $rows->where('kind', 'party')->pluck('partyname')->values()->all(),
            'totals' => $rows->where('kind', '!==', 'party')->pluck('type')->values()->all(),
        ];
    }

    private function assertListed(string $needle, array $haystack, bool $expected = true): void
    {
        $found = collect($haystack)->contains(fn ($row) => str_contains((string) $row, $needle));

        $this->assertSame($expected, $found, $needle.($expected ? ' should be listed' : ' should not be listed'));
    }

    /** @return array<string, array{0: string}> */
    public static function screens(): array
    {
        return ['Filament' => ['filament'], 'Classic' => ['classic']];
    }

    private function listed(string $screen, bool $showzero): array
    {
        return $screen === 'filament' ? $this->filament($showzero) : $this->classic('/partybalances'.($showzero ? '?showzero=1' : ''));
    }

    #[DataProvider('screens')]
    public function test_a_party_with_both_balances_at_zero_is_not_listed(string $screen): void
    {
        $parties = $this->listed($screen, false)['parties'];

        $this->assertListed('Zero Party', $parties, false);
        $this->assertListed('Quiet Party', $parties, false);
        $this->assertListed('Last Zero Party', $parties, false);
    }

    #[DataProvider('screens')]
    public function test_a_party_with_only_one_balance_is_still_listed(string $screen): void
    {
        $parties = $this->listed($screen, false)['parties'];

        $this->assertListed('Metal Party', $parties);
        $this->assertListed('Money Party', $parties);
    }

    #[DataProvider('screens')]
    public function test_no_party_type_prints_a_total_row(string $screen): void
    {
        foreach ([false, true] as $showzero) {
            $listed = $this->listed($screen, $showzero);

            // the parties stay listed (ordered by type), and no TOTAL row follows any type
            $this->assertListed('Debit Party', $listed['parties']);
            $this->assertListed('Credit Party', $listed['parties']);
            $this->assertNotContains('TOTAL', $listed['totals']);
            foreach (['Zero Type Test', 'Live Type Test', 'Even Type Test', 'Last Type Test'] as $type) {
                $this->assertNotContains($type, $listed['totals']);
            }
            // Filament: the one GRAND TOTAL, the last row; Classic: no total row in the body (the <tfoot> holds it)
            $this->assertSame($screen === 'filament' ? ['GRAND TOTAL'] : [], $listed['totals']);
        }
    }

    public function test_the_one_overall_total_adds_up_every_party_in_both_uis(): void
    {
        // the Filament GRAND TOTAL (its last row) and the Classic <tfoot> are the same figures, column by column
        $classic = $this->get('/partybalances?showzero=1')->assertOk();
        $rows = PartyBalances::rows(null, true, $classic->viewData('metalTabs'));
        $last = end($rows);
        $this->assertSame('GRAND TOTAL', strip_tags($last['name']));
        $this->assertSame(strip_tags(PartyBalances::baseMoney($classic->viewData('totalcurrencybalance'))), strip_tags($last['currency']));
        if ($classic->viewData('showmetal')) {
            $this->assertSame(strip_tags(PartyBalances::weight($classic->viewData('totalmetalbalance'))), strip_tags($last['metal']));
        }
        foreach ($classic->viewData('totalmetals') as $id => $grams) {
            $this->assertSame(strip_tags(PartyBalances::weight($grams)), strip_tags($last['metal_'.$id]), 'metal '.$id);
        }

        // the Classic footer is that same overall total, labelled, at the end of the table
        $html = (string) $classic->getContent();
        $table = substr($html, strpos($html, 'id="table"'));
        $table = substr($table, 0, strpos($table, '</table>'));
        $this->assertMatchesRegularExpression('~<tfoot>\s*<tr>\s*<th></th>\s*<th>GRAND TOTAL</th>~', $table);
        $this->assertStringNotContainsString('<b>TOTAL</b>', $table);
        $this->assertStringNotContainsString('background-color:#cfe2ff', $table);
    }

    #[DataProvider('screens')]
    public function test_show_zero_brings_them_all_back(string $screen): void
    {
        $listed = $this->listed($screen, true);

        $this->assertListed('Zero Party', $listed['parties']);
        $this->assertListed('Quiet Party', $listed['parties']);
    }

    public function test_hiding_the_zeros_does_not_move_the_grand_totals(): void
    {
        $this->assertSame(collect(PartyBalances::rows(null, true))->last(), collect(PartyBalances::rows(null, false))->last());

        $hidden = $this->get('/partybalances')->assertOk();
        $shown = $this->get('/partybalances?showzero=1')->assertOk();

        $this->assertEqualsWithDelta($shown->viewData('totalmetalbalance'), $hidden->viewData('totalmetalbalance'), 0.0001);
        $this->assertEqualsWithDelta($shown->viewData('totalcurrencybalance'), $hidden->viewData('totalcurrencybalance'), 0.0001);
    }

    public function test_the_filament_page_opens_without_the_zeros(): void
    {
        Livewire::test(PartyBalances::class)
            ->assertSee('Money Party')
            ->assertDontSee('Zero Party')
            ->assertDontSee('Zero Type Test');
    }

    public function test_the_classic_page_opens_without_the_zeros(): void
    {
        $html = (string) $this->get('/partybalances')->assertOk()->getContent();

        // the layout's modals list every party, so read only the report's own table
        $table = substr($html, strpos($html, 'id="table"'));
        $table = substr($table, 0, strpos($table, '</table>'));

        $this->assertStringContainsString('Money Party', $table);
        $this->assertStringNotContainsString('Zero Party', $table);
        $this->assertStringNotContainsString('Zero Type Test', $table);
    }
}
