<?php

namespace Tests\Feature;

use App\Filament\Pages\LoanDashboard\CollateralItems;
use App\Filament\Resources\Loans\Pages\ListLoans;
use App\Filament\Resources\MetalRevaluations\Pages\ListMetalRevaluations;
use App\Filament\Resources\Openings\Pages\CreateOpening;
use App\Filament\Resources\Openings\Pages\ListOpenings;
use App\Filament\Resources\Openings\Schemas\OpeningForm;
use App\Filament\Resources\Openings\Widgets\OpeningKaratTotals;
use App\Filament\Resources\TransferMetals\Pages\ListTransferMetals;
use App\Models\Party;
use App\Models\User;
use App\Support\BalanceCache;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The stock register lists with the metal types, on both UIs: metal openings (Metal column, filter,
 * footer and karat totals per metal), the Open Metal entry (items of the branch's metals only, refused
 * otherwise, totals per metal), metal revaluations, metal transfers and loans (Metal column, filter,
 * collateral subtotals per metal).
 *
 * Two branches of their own: one trading Gold only, one trading Gold and "MRL Silver". On the mixed
 * branch: an opening of both metals (gold 10 g / 9.16 g pure / 100 making, silver 20 g / 18.5 g pure /
 * 50 making) and a gold-only opening (5 g); a revaluation of both metals and a gold-only one; a gold and
 * a silver transfer; a gold and a silver loan. The admin acts with the mixed branch as his own.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/MetalRegisterListsTest.php
 */
class MetalRegisterListsTest extends TestCase
{
    use InsertsLegacyRows;

    private int $goldBranch;

    private int $mixedBranch;

    private int $silver;

    /** @var array<string, int> */
    private array $item = [];

    /** @var array<string, int> */
    private array $id = [];

    private User $admin;

    private int $wa;

    private int $aa;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        config(['legacy.branch_limit' => 100]);

        $this->wa = (int) cfg('weight_accuracy');
        $this->aa = (int) cfg('amount_accuracy');

        $this->goldBranch = $this->row('tbl_branch', ['name' => 'MRL Gold Branch']);
        $this->mixedBranch = $this->row('tbl_branch', ['name' => 'MRL Mixed Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'MRL Silver', 'rate' => 3.5]);

        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixedBranch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'MRL-GOLD', 'description' => 'MRL gold bar', 'karat' => '22', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 2, 'metal_type_id' => Metal::GOLD]),
            'silver' => $this->row('tbl_item', ['item_code' => 'MRL-SILVER', 'description' => 'MRL silver bar', 'karat' => '925', 'standard_purity' => 0.925, 'actual_purity' => 0.925, 'barcodeable' => 2, 'metal_type_id' => $this->silver]),
        ];

        // openings: one of both metals, one of gold only
        $this->id['mixedOpening'] = $this->row('tbl_opening', ['date' => '2026-02-01', 'totalquantity' => 3, 'totalgweight' => 30, 'totalpweight' => 27.66, 'subtotalmaking' => 150, 'totalmaking' => 150, 'branch' => $this->mixedBranch]);
        $this->openingLine($this->id['mixedOpening'], 'gold', 1, 10, 9.16, 100);
        $this->openingLine($this->id['mixedOpening'], 'silver', 2, 20, 18.5, 50);
        $this->id['goldOpening'] = $this->row('tbl_opening', ['date' => '2026-02-02', 'totalquantity' => 1, 'totalgweight' => 5, 'totalpweight' => 4.58, 'subtotalmaking' => 40, 'totalmaking' => 40, 'branch' => $this->mixedBranch]);
        $this->openingLine($this->id['goldOpening'], 'gold', 1, 5, 4.58, 40);

        // revaluations: one of both metals, one of gold only
        $this->id['mixedRevaluation'] = $this->row('tbl_metal_revaluation', ['reference' => 'MRL-RV-1', 'date' => '2026-02-03', 'branch' => $this->mixedBranch, 'line_count' => 2, 'old_gweight' => 30, 'new_gweight' => 29, 'weight_difference' => -1, 'amount_difference' => -110]);
        $this->revaluationLine($this->id['mixedRevaluation'], 'gold', 10, 9.5, -100);
        $this->revaluationLine($this->id['mixedRevaluation'], 'silver', 20, 19.5, -10);
        $this->id['goldRevaluation'] = $this->row('tbl_metal_revaluation', ['reference' => 'MRL-RV-2', 'date' => '2026-02-04', 'branch' => $this->mixedBranch, 'line_count' => 1, 'old_gweight' => 7, 'new_gweight' => 7.5, 'weight_difference' => 0.5, 'amount_difference' => 30]);
        $this->revaluationLine($this->id['goldRevaluation'], 'gold', 7, 7.5, 30);

        // transfers out of the mixed branch, non-barcode
        foreach (['gold' => 4, 'silver' => 8] as $metal => $gweight) {
            $this->id[$metal.'Transfer'] = $this->row('tbl_transfer_metal', ['date' => '2026-02-05', 'type' => 2, 'item_id' => $this->item[$metal], 'from_branch' => $this->mixedBranch, 'to_branch' => $this->goldBranch, 'quantity' => 1, 'gweight' => $gweight, 'purity' => 0.9, 'pweight' => $gweight * 0.9]);
        }

        // open loans on non-barcode collateral
        foreach (['gold' => [6, 5.5], 'silver' => [40, 37]] as $metal => [$gweight, $pweight]) {
            $this->id[$metal.'Loan'] = $this->row('tbl_loan', ['loanrefnumber' => 'MRL-L-'.$metal, 'date' => '2026-02-06', 'item_id' => $this->item[$metal], 'quantity' => 1, 'gweight' => $gweight, 'pweight' => $pweight, 'amount' => 1000, 'duration' => 3, 'mir' => 1, 'status' => 0, 'end_date' => '2026-05-06']);
        }

        // the admin, seeing the mixed branch only (not saved)
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->admin->branch = $this->mixedBranch;
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();

        parent::tearDown();
    }

    private function openingLine(int $opening, string $metal, int $quantity, float $gweight, float $pweight, float $making): void
    {
        $this->row('tbl_opening_details', ['opening_id' => $opening, 'item_id' => $this->item[$metal], 'description' => 'MRL '.$metal, 'purity' => $pweight / $gweight, 'quantity' => $quantity, 'gweight' => $gweight, 'pweight' => $pweight, 'unitmaking' => $making / $gweight, 'totalmaking' => $making, 'branch' => $this->mixedBranch]);
    }

    private function revaluationLine(int $revaluation, string $metal, float $old, float $new, float $amount): void
    {
        $this->row('tbl_metal_revaluation_details', ['revaluation_id' => $revaluation, 'item_id' => $this->item[$metal], 'barcodeable' => 2, 'quantity' => 1, 'old_gweight' => $old, 'new_gweight' => $new, 'weight_difference' => $new - $old, 'amount_difference' => $amount, 'branch' => $this->mixedBranch]);
    }

    private function g(float $value): string
    {
        return number_format($value, $this->wa).' g';
    }

    /** The admin of every branch: the entry pages let him choose the branch. */
    private function seeAllBranches(): void
    {
        $this->admin->branch = 0;
        $this->actingAs($this->admin);
    }

    private function onGoldBranch(): void
    {
        $this->admin->branch = $this->goldBranch;
        $this->actingAs($this->admin);
    }

    // ------------------------------------------------------------------ helper

    public function test_the_split_sums_lines_per_document_and_metal(): void
    {
        $sums = MetalDocumentSplit::sums('tbl_opening_details', 'opening_id', ['gweight', 'pweight'], [$this->id['mixedOpening'], $this->id['goldOpening']]);

        $this->assertSame([Metal::GOLD, $this->silver], array_keys($sums[$this->id['mixedOpening']]));
        $this->assertEqualsWithDelta(20, $sums[$this->id['mixedOpening']][$this->silver]['gweight'], 0.0001);
        $this->assertSame([Metal::GOLD], array_keys($sums[$this->id['goldOpening']]));

        $totals = MetalDocumentSplit::totals($sums);
        $this->assertEqualsWithDelta(15, $totals[Metal::GOLD]['gweight'], 0.0001);
        $this->assertSame([$this->silver], array_keys(MetalDocumentSplit::totals($sums, $this->silver)));

        $this->assertTrue(MetalDocumentSplit::shown($this->mixedBranch));
        $this->assertFalse(MetalDocumentSplit::shown($this->goldBranch));
        $this->assertNull(MetalDocumentSplit::pick($this->silver, $this->goldBranch));
    }

    public function test_karat_totals_are_grouped_by_metal_in_the_gold_order(): void
    {
        $nine = $this->row('tbl_item', ['item_code' => 'MRL-9K', 'karat' => '9', 'barcodeable' => 2, 'metal_type_id' => Metal::GOLD]);
        $eighteen = $this->row('tbl_item', ['item_code' => 'MRL-18K', 'karat' => '18', 'barcodeable' => 2, 'metal_type_id' => Metal::GOLD]);
        foreach ([$nine, $eighteen] as $item) {
            $this->row('tbl_opening_details', ['opening_id' => $this->id['goldOpening'], 'item_id' => $item, 'gweight' => 1, 'totalmaking' => 1, 'branch' => $this->mixedBranch]);
        }

        $groups = MetalDocumentSplit::karatTotals('tbl_opening_details', 'opening_id', [$this->id['mixedOpening'], $this->id['goldOpening']]);

        $this->assertSame([Metal::GOLD, $this->silver], array_keys($groups));
        // the legacy gold order, then a karat it did not know
        $this->assertSame(['18', '22', '9'], array_map('strval', array_keys($groups[Metal::GOLD]['karats'])));
        $this->assertEqualsWithDelta(17, $groups[Metal::GOLD]['gweight'], 0.0001);
        $this->assertSame(['925'], array_map('strval', array_keys($groups[$this->silver]['karats'])));
        $this->assertSame('925', MetalDocumentSplit::karatLabel($this->silver, '925'));
        $this->assertSame('22 K', MetalDocumentSplit::karatLabel(Metal::GOLD, '22'));

        $silverOnly = MetalDocumentSplit::karatTotals('tbl_opening_details', 'opening_id', [$this->id['mixedOpening']], $this->silver);
        $this->assertSame([$this->silver], array_keys($silverOnly));
    }

    // ------------------------------------------------------------------ metal openings

    public function test_the_classic_openings_list_shows_each_metal(): void
    {
        $html = $this->get('/viewopeningsm')->assertOk()
            ->assertSee('id="openingmetalfilter"', false)
            ->assertSee('<th>Metal</th>', false)
            // the mixed opening: each metal with its own weight, gross and pure
            ->assertSee('Gold '.$this->g(10).' · MRL Silver '.$this->g(20))
            ->assertSee('Gold '.$this->g(9.16).' · MRL Silver '.$this->g(18.5))
            ->getContent();

        // the footer: a line per metal, never one gram total
        $this->assertMatchesRegularExpression('/ej-metal-total" data-metal="'.Metal::GOLD.'">.*?'.preg_quote(number_format(15, $this->wa)).'/s', $html);
        $this->assertMatchesRegularExpression('/ej-metal-total" data-metal="'.$this->silver.'">.*?'.preg_quote(number_format(20, $this->wa)).'/s', $html);
        $this->assertStringNotContainsString(number_format(35, $this->wa), $html);

        // totals by karat: per metal
        $this->assertStringContainsString('Total Gold', $html);
        $this->assertStringContainsString('Total MRL Silver', $html);
        $this->assertStringContainsString('<td>925</td>', $html);
        $this->assertStringContainsString('<td>22 K</td>', $html);
    }

    public function test_the_classic_openings_metal_filter(): void
    {
        $html = $this->get('/viewopeningsm?metal='.$this->silver)->assertOk()
            ->assertSee('/viewopening?id='.$this->id['mixedOpening'].'"', false)
            ->assertDontSee('/viewopening?id='.$this->id['goldOpening'].'"', false)
            ->getContent();

        // the mixed opening's silver part only
        $this->assertStringContainsString('<td>'.number_format(20, $this->wa).' <b>g</b></td>', $html);
        $this->assertStringContainsString('<td>'.number_format(18.5, $this->wa).' <b>g</b></td>', $html);
        $this->assertStringNotContainsString('data-metal="'.Metal::GOLD.'"', $html);
        $this->assertStringNotContainsString('<td>22 K</td>', $html);
        $this->assertStringContainsString('<td>925</td>', $html);
    }

    public function test_a_gold_only_branch_sees_the_openings_list_as_before(): void
    {
        $this->onGoldBranch();
        $gold = $this->row('tbl_opening', ['date' => '2026-02-01', 'totalquantity' => 1, 'totalgweight' => 5, 'totalpweight' => 4.58, 'totalmaking' => 40, 'branch' => $this->goldBranch]);
        $this->row('tbl_opening_details', ['opening_id' => $gold, 'item_id' => $this->item['gold'], 'quantity' => 1, 'gweight' => 5, 'pweight' => 4.58, 'totalmaking' => 40, 'branch' => $this->goldBranch]);

        $html = $this->get('/viewopeningsm?metal='.$this->silver)->assertOk()
            ->assertDontSee('openingmetalfilter')
            ->assertDontSee('<th>Metal</th>', false)
            ->assertDontSee('Total Gold')
            // the filter is ignored: the gold opening still shows
            ->assertSee('/viewopening?id='.$gold.'"', false)
            ->getContent();

        $this->assertStringContainsString('<td>22 K</td>', $html);
    }

    public function test_the_filament_openings_list_shows_each_metal(): void
    {
        Livewire::test(ListOpenings::class)
            ->assertCanSeeTableRecords([$this->id['mixedOpening'], $this->id['goldOpening']])
            ->assertTableColumnVisible('metal')
            ->assertSee('Gold '.$this->g(10).' · MRL Silver '.$this->g(20))
            // the footer per metal
            ->assertSee('MRL Silver '.number_format(20, $this->wa).' <b>g</b>', false)
            ->assertSee('Gold '.number_format(15, $this->wa).' <b>g</b>', false)
            ->filterTable('metal', $this->silver)
            ->assertCanSeeTableRecords([$this->id['mixedOpening']])
            ->assertCanNotSeeTableRecords([$this->id['goldOpening']])
            ->assertDontSee('Gold '.number_format(15, $this->wa).' <b>g</b>', false);
    }

    public function test_the_filament_karat_totals_are_per_metal(): void
    {
        Livewire::test(OpeningKaratTotals::class)
            ->assertSee('Gold · 22 K')
            ->assertSee('MRL Silver · 925')
            ->assertSee('Total Gold')
            ->assertSee('Total MRL Silver')
            ->assertSee($this->g(15));

        Livewire::test(OpeningKaratTotals::class, ['tableFilters' => ['metal' => ['value' => (string) $this->silver]]])
            ->assertSee('925')
            ->assertDontSee('22 K')
            ->assertDontSee('Total Gold');
    }

    public function test_a_gold_only_branch_sees_the_filament_openings_as_before(): void
    {
        $this->onGoldBranch();

        Livewire::test(ListOpenings::class)
            ->assertTableColumnHidden('metal')
            ->assertTableFilterHidden('metal');

        Livewire::test(OpeningKaratTotals::class)->assertDontSee('Total Gold');
    }

    // ------------------------------------------------------------------ Open Metal entry

    public function test_the_classic_open_metal_refuses_an_untraded_metal(): void
    {
        $this->seeAllBranches();
        Party::ensureShareholders();
        $shareholder = (int) Party::defaultShareholder($this->goldBranch);

        $this->post('/openmetal?branch='.$this->goldBranch, [
            'saveopenmetal' => '1', 'openmetalbranch' => $this->goldBranch, 'date' => '01/02/2026', 'from_party' => $shareholder,
            'totalquantityshow' => 1, 'totalgweightshow' => 20, 'totalpweightshow' => 18.5,
            'item_id' => [$this->item['silver']], 'productqty' => [1], 'productgweight' => [20], 'productpweight' => [18.5],
            'productunitmaking' => [1], 'producttotalmaking' => [20], 'productbarcodeable' => [2], 'productdesc' => ['MRL silver'], 'productpurity' => [0.925],
        ])->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'does not trade the metal of: MRL-SILVER'));

        $this->assertFalse(DB::table('tbl_opening')->where('branch', $this->goldBranch)->exists());
    }

    public function test_the_classic_open_metal_offers_the_branch_metals_and_totals_per_metal(): void
    {
        $this->seeAllBranches();
        // the item picker of the line template (other modals of the layout list items of their own)
        $picker = function (string $html): string {
            $this->assertSame(1, preg_match('/name="item_id\[\]".*?Select Item<\/option>(.*?)<\/select>/', $html, $m));

            return $m[1];
        };

        $gold = $this->get('/openmetal?branch='.$this->goldBranch)->assertOk()
            ->assertDontSee('id="openmetaltotals"', false)
            ->getContent();
        $this->assertStringContainsString('MRL-GOLD', $picker($gold));
        $this->assertStringNotContainsString('MRL-SILVER', $picker($gold));

        $mixed = $this->get('/openmetal?branch='.$this->mixedBranch)->assertOk()
            ->assertSee('id="openmetaltotals"', false)
            ->assertSee('"'.$this->item['silver'].'":'.$this->silver, false)
            ->getContent();
        $this->assertStringContainsString('MRL-SILVER', $picker($mixed));
    }

    public function test_the_filament_open_metal_refuses_an_untraded_metal(): void
    {
        Party::ensureShareholders();
        $shareholder = (int) Party::defaultShareholder($this->goldBranch);
        $line = ['item_id' => $this->item['silver'], 'description' => 'MRL silver', 'purity' => 0.925, 'quantity' => 1, 'gweight' => 20, 'pweight' => 18.5, 'unitmaking' => 1, 'totalmaking' => 20, 'barcodeable' => 2, 'pieces' => []];

        // the item select offers the branch's metals only
        $this->assertArrayHasKey($this->item['gold'], OpeningForm::itemOptions($this->goldBranch));
        $this->assertArrayNotHasKey($this->item['silver'], OpeningForm::itemOptions($this->goldBranch));
        $this->assertArrayHasKey($this->item['silver'], OpeningForm::itemOptions($this->mixedBranch));

        // the save refuses it, with the bills' message
        try {
            OpeningForm::validate(['branch' => $this->goldBranch, 'from_party' => $shareholder, 'lines' => [$line]], isNew: true);
            $this->fail('An untraded metal was accepted');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('does not trade the metal of: MRL-SILVER', $e->errors()['data.branch'][0]);
        }

        $this->seeAllBranches();
        Livewire::test(CreateOpening::class)
            ->fillForm(['branch' => $this->goldBranch, 'date' => '2026-02-01', 'from_party' => $shareholder, 'lines' => [$line]])
            ->call('create')
            ->assertHasErrors();
        $this->assertFalse(DB::table('tbl_opening')->where('branch', $this->goldBranch)->exists());
    }

    public function test_the_filament_open_metal_totals_each_metal(): void
    {
        $gold = ['item_id' => $this->item['gold'], 'gweight' => 10, 'pweight' => 9.16];
        $silver = ['item_id' => $this->item['silver'], 'gweight' => 20, 'pweight' => 18.5];

        $this->assertSame($this->g(10), OpeningForm::weightTotal([$gold], 'gweight'));
        $this->assertSame('Gold '.$this->g(10).' · MRL Silver '.$this->g(20), OpeningForm::weightTotal([$gold, $silver], 'gweight'));
        $this->assertSame('Gold '.$this->g(9.16).' · MRL Silver '.$this->g(18.5), OpeningForm::weightTotal([$gold, $silver], 'pweight'));
    }

    // ------------------------------------------------------------------ metal revaluations

    public function test_the_classic_revaluations_list_shows_each_metal(): void
    {
        $this->get('/viewmetalrevaluations')->assertOk()
            ->assertSee('id="revaluationmetalfilter"', false)
            ->assertSee('Gold '.$this->g(9.5).' · MRL Silver '.$this->g(19.5))
            ->assertSee('Gold '.$this->g(10).' · MRL Silver '.$this->g(20))
            ->assertSee('Gold -'.$this->g(0.5).' · MRL Silver -'.$this->g(0.5));

        $this->get('/viewmetalrevaluations?metal='.$this->silver)->assertOk()
            ->assertSee('/viewmetalrevaluation?id='.$this->id['mixedRevaluation'].'"', false)
            ->assertDontSee('/viewmetalrevaluation?id='.$this->id['goldRevaluation'].'"', false)
            // the silver part of the amount difference
            ->assertSee('-'.number_format(10, $this->aa))
            ->assertDontSee('-'.number_format(110, $this->aa));

        $this->onGoldBranch();
        $this->get('/viewmetalrevaluations')->assertOk()->assertDontSee('revaluationmetalfilter');
    }

    public function test_the_filament_revaluations_list_shows_each_metal(): void
    {
        Livewire::test(ListMetalRevaluations::class)
            ->assertCanSeeTableRecords([$this->id['mixedRevaluation'], $this->id['goldRevaluation']])
            ->assertSee('Gold '.$this->g(9.5).' · MRL Silver '.$this->g(19.5))
            ->filterTable('metal', $this->silver)
            ->assertCanSeeTableRecords([$this->id['mixedRevaluation']])
            ->assertCanNotSeeTableRecords([$this->id['goldRevaluation']])
            ->assertSee('-'.number_format(10, $this->aa))
            ->assertDontSee('-'.number_format(110, $this->aa));

        $this->onGoldBranch();
        Livewire::test(ListMetalRevaluations::class)->assertTableColumnHidden('metal')->assertTableFilterHidden('metal');
    }

    // ------------------------------------------------------------------ metal transfers

    public function test_the_transfers_lists_show_the_metal_and_filter_by_it(): void
    {
        $this->get('/viewtransfersmt')->assertOk()
            ->assertSee('id="transfermetalfilter"', false)
            ->assertSee('<td class="ej-metal">MRL Silver</td>', false)
            ->assertSee('<td class="ej-metal">Gold</td>', false);

        $this->get('/viewtransfersmt?metal='.$this->silver)->assertOk()
            ->assertSee('transfermetalaudit?transfer='.$this->id['silverTransfer'].'"', false)
            ->assertDontSee('transfermetalaudit?transfer='.$this->id['goldTransfer'].'"', false);

        Livewire::test(ListTransferMetals::class)
            ->assertCanSeeTableRecords([$this->id['goldTransfer'], $this->id['silverTransfer']])
            ->assertTableColumnStateSet('metal', 'MRL Silver', $this->id['silverTransfer'])
            ->filterTable('metal', $this->silver)
            ->assertCanSeeTableRecords([$this->id['silverTransfer']])
            ->assertCanNotSeeTableRecords([$this->id['goldTransfer']]);

        $this->onGoldBranch();
        $this->get('/viewtransfersmt')->assertOk()->assertDontSee('transfermetalfilter')->assertDontSee('class="ej-metal"', false);
        Livewire::test(ListTransferMetals::class)->assertTableColumnHidden('metal')->assertTableFilterHidden('metal');
    }

    // ------------------------------------------------------------------ loans

    public function test_the_loans_lists_show_the_metal_and_filter_by_it(): void
    {
        $this->get('/viewloans')->assertOk()
            ->assertSee('id="loanmetalfilter"', false)
            ->assertSee('<td class="ej-metal">MRL Silver</td>', false);

        $this->get('/viewloans?metal='.$this->silver)->assertOk()
            ->assertSee('/editloan?id='.$this->id['silverLoan'].'"', false)
            ->assertDontSee('/editloan?id='.$this->id['goldLoan'].'"', false);

        Livewire::test(ListLoans::class)
            ->assertTableColumnStateSet('metal', 'MRL Silver', $this->id['silverLoan'])
            ->filterTable('metal', $this->silver)
            ->assertCanSeeTableRecords([$this->id['silverLoan']])
            ->assertCanNotSeeTableRecords([$this->id['goldLoan']]);

        $this->onGoldBranch();
        $this->get('/viewloans')->assertOk()->assertDontSee('loanmetalfilter');
        Livewire::test(ListLoans::class)->assertTableColumnHidden('metal')->assertTableFilterHidden('metal');
    }

    public function test_the_loan_dashboard_subtotals_each_metal(): void
    {
        $html = $this->get('/dashboardloan')->assertOk()
            ->assertSee('<td class="ej-metal">MRL Silver</td>', false)
            ->getContent();
        $this->assertMatchesRegularExpression('/ej-metal-total" data-metal="'.$this->silver.'">.*?MRL Silver.*?'.preg_quote(number_format(40, $this->wa)).'/s', $html);
        $this->assertMatchesRegularExpression('/ej-metal-total" data-metal="'.Metal::GOLD.'">/', $html);

        Livewire::test(CollateralItems::class)
            ->assertTableColumnVisible('metal')
            ->assertSee('MRL Silver '.number_format(40, $this->wa).' <b>g</b>', false);

        $this->onGoldBranch();
        $this->get('/dashboardloan')->assertOk()->assertDontSee('ej-metal-total');
        Livewire::test(CollateralItems::class)->assertTableColumnHidden('metal');
    }
}
