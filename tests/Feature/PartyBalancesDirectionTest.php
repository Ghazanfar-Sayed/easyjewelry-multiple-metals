<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyBalances;
use App\Models\User;
use App\Support\BalanceCache;
use App\Support\Metal;
use App\Support\PartyBalanceDisplay;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Party Balances, look only: each balance shows its absolute value with a direction chip — a positive
 * balance (the party owes the company, fetchpartbal()) "You'll receive", a negative one "You'll pay", zero
 * "Settled" — in both UIs, while the exports keep the signed legacy figures exactly.
 *
 * A gold-only branch with three parties: one owes 1,000 (debit opening), one is owed 250 and 12 g
 * (credit openings), one is settled.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/PartyBalancesDirectionTest.php
 */
class PartyBalancesDirectionTest extends TestCase
{
    use InsertsLegacyRows;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        config(['legacy.branch_limit' => 100]);

        $branch = $this->row('tbl_branch', ['name' => 'PBD Branch']);
        DB::table('tbl_branch_metal_type')->insert(['branch_id' => $branch, 'metal_type_id' => Metal::GOLD]);
        Metal::flush();

        $party = fn (string $name, array $values) => $this->row('tbl_party', ['party_name' => $name, 'contact_number' => 'PBD-'.$name, 'type' => 2, 'currency' => 1, 'branch' => $branch] + $values);
        $party('PBD RECEIVE', ['currency_opening_balance' => 1000, 'currency_opening_creditdebit' => 1]);
        $party('PBD PAY', ['currency_opening_balance' => 250, 'currency_opening_creditdebit' => 0, 'metal_opening_balance' => 12, 'metal_opening_creditdebit' => 0]);
        $party('PBD SETTLED', []);

        $admin = User::where('role', 1)->firstOrFail();
        $admin->branch = $branch;
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();

        parent::tearDown();
    }

    private function money(float $v): string
    {
        return number_format($v, (int) cfg('amount_accuracy'));
    }

    private function grams(float $v): string
    {
        return number_format($v, (int) cfg('weight_accuracy'));
    }

    public function test_the_sign_maps_to_the_direction(): void
    {
        $this->assertSame(PartyBalanceDisplay::RECEIVE, PartyBalanceDisplay::direction(1000, 2));
        $this->assertSame(PartyBalanceDisplay::PAY, PartyBalanceDisplay::direction(-0.01, 2));
        $this->assertSame(PartyBalanceDisplay::SETTLED, PartyBalanceDisplay::direction(0, 2));
        // what prints as zero is settled
        $this->assertSame(PartyBalanceDisplay::SETTLED, PartyBalanceDisplay::direction(-0.0004, 3));
        $this->assertSame('You\'ll receive', PartyBalanceDisplay::label(PartyBalanceDisplay::RECEIVE));
        $this->assertSame('You\'ll pay', PartyBalanceDisplay::label(PartyBalanceDisplay::PAY));
        $this->assertSame('Settled', PartyBalanceDisplay::label(PartyBalanceDisplay::SETTLED));
        // the money of a row leads its actions, then its first open metal
        $this->assertSame(['direction' => PartyBalanceDisplay::PAY, 'source' => 'metal'], PartyBalanceDisplay::context(0.0, [0.0, -5.0], 2, 3));
    }

    public function test_the_classic_rows_carry_their_direction(): void
    {
        $html = (string) $this->get('/partybalances?showzero=1')->assertOk()->getContent();
        $start = strpos($html, 'id="table"');
        $table = substr($html, $start, strpos($html, '</table>', $start) - $start);

        $row = function (string $party) use ($table): string {
            $this->assertMatchesRegularExpression('~<tr class="ej-pb-row[^"]*">(?:(?!</tr>).)*'.$party.'~s', $table);
            preg_match('~<tr class="ej-pb-row ej-pb-row--(\w+)">((?:(?!</tr>).)*'.$party.'(?:(?!</tr>).)*)</tr>~s', $table, $m);

            return $m[1].'|'.$m[2];
        };

        $receive = $row('PBD RECEIVE');
        $this->assertStringStartsWith('receive|', $receive);
        $this->assertStringContainsString('ej-pb-chip--receive', $receive);
        $this->assertStringContainsString('You will receive '.$this->money(1000).' AED from PBD RECEIVE', $receive);
        $this->assertStringContainsString('Send Reminder', $receive);
        $this->assertStringContainsString('Record Payment', $receive);

        $pay = $row('PBD PAY');
        $this->assertStringStartsWith('pay|', $pay);
        $this->assertStringContainsString('ej-pb-chip--pay', $pay);
        $this->assertStringContainsString('You will pay '.$this->money(250).' AED to PBD PAY', $pay);
        $this->assertStringContainsString('You owe PBD PAY '.$this->grams(12).' g of metal', $pay);
        // the absolute value on screen, the signed legacy cell kept for the exports
        $this->assertStringContainsString('<span class="ej-pb-num">'.$this->money(250).'</span>', $pay);
        $this->assertStringContainsString('<span class="ej-pb-export" hidden>'.$this->money(-250).' <b>AED</b></span>', $pay);
        $this->assertStringContainsString('Record Payment', $pay);
        $this->assertStringNotContainsString('Send Reminder', $pay);

        $settled = $row('PBD SETTLED');
        $this->assertStringStartsWith('settled|', $settled);
        $this->assertStringContainsString('ej-pb-chip--settled', $settled);
        // the statement where View Ledger was
        $this->assertStringContainsString('>Statement</a>', $settled);
        $this->assertStringNotContainsString('View Ledger', $settled);
        $this->assertStringNotContainsString('Record Payment', $settled);

        // the export source: the orthogonal "export" data reads the legacy cell, the legacy total row is unchanged
        $this->assertStringContainsString("orthogonal: 'export'", $html);
        $this->assertMatchesRegularExpression('~<tfoot>\s*<tr>\s*<th></th>\s*<th>GRAND TOTAL</th>\s*<th>'.preg_quote($this->grams(-12), '~').' <b>g</b></th>\s*<th>'.preg_quote($this->money(750), '~').' <b>AED</b></th>~', $table);

        // the summary strip: net = the GRAND TOTAL, to receive / to pay from the rows
        $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5);
        $this->assertStringContainsString('Net balance: You\'ll receive '.$this->money(750).' AED', $text);
        $this->assertStringContainsString('To receive: '.$this->money(1000).' AED, 1 party owes you', $text);
        $this->assertStringContainsString('To pay: '.$this->money(250).' AED, you owe 1 party', $text);
    }

    public function test_the_filament_rows_carry_their_direction(): void
    {
        Livewire::test(PartyBalances::class, ['filters' => ['showzero' => true]])
            ->assertSeeHtml('ej-pb-chip--receive')
            ->assertSeeHtml('ej-pb-chip--pay')
            ->assertSeeHtml('ej-pb-chip--settled')
            ->assertSee('You will receive '.$this->money(1000).' AED from PBD RECEIVE')
            ->assertSee('You will pay '.$this->money(250).' AED to PBD PAY')
            ->assertSee('Settled with PBD SETTLED: '.$this->money(0).' AED')
            ->assertSeeHtml('<span class="ej-pb-export" hidden>'.$this->money(-250).' <b>AED</b></span>')
            ->assertSeeInOrder(['PBD RECEIVE', 'Send Reminder', 'Record Payment', 'PBD PAY', 'Record Payment', 'PBD SETTLED', 'Statement'])
            ->assertSee('Net balance: You\'ll receive '.$this->money(750).' AED');
    }

    public function test_the_exports_keep_the_signed_legacy_figures(): void
    {
        // rows() (the AI tool, the tests) carries no display figures
        foreach (PartyBalances::rows(null, true) as $row) {
            $this->assertArrayNotHasKey('_fig', $row);
        }

        $csv = base64_decode(Livewire::test(PartyBalances::class, ['filters' => ['showzero' => true]])->callAction('exportCsv')->effects['download']['content']);
        $this->assertStringContainsString('Type,Name,"Metal Balance","Currency Balance"', $csv);
        $this->assertStringContainsString('"PBD Branch : PBD RECEIVE PBD-PBD RECEIVE (AED)","'.$this->grams(0).' g","'.$this->money(1000).' AED"', $csv);
        $this->assertStringContainsString('"PBD Branch : PBD PAY PBD-PBD PAY (AED)","'.$this->grams(-12).' g","'.$this->money(-250).' AED"', $csv);
        $this->assertStringContainsString(',"GRAND TOTAL","'.$this->grams(-12).' g","'.$this->money(750).' AED"', $csv);
        foreach (['You\'ll', 'You will', 'Settled', 'Send Reminder', 'Record Payment', 'View Ledger', '↓', '↑', '✓'] as $chrome) {
            $this->assertStringNotContainsString($chrome, $csv);
        }
    }
}
