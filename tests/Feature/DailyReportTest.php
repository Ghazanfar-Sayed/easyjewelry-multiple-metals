<?php

namespace Tests\Feature;

use App\Filament\Pages\DailyReport\Revaluations;
use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Models\MetalRevaluation;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Daily Report: the Metal Revaluations section and the per-row View / Edit buttons, in the
 * classic page (/dailyreport) and the Filament page (/admin/daily-report).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/DailyReportTest.php
 */
class DailyReportTest extends TestCase
{
    /** A day the seeders leave empty, so the section holds only this test's rows. */
    private const DATE = '2001-02-03';

    private int $draftId = 0;

    private int $postedId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->draftId = $this->revaluation('RV-DR-DRAFT', MetalRevaluation::STATUS_DRAFT, 1.5, 20);
        $this->postedId = $this->revaluation('RV-DR-POSTED', MetalRevaluation::STATUS_POSTED, -2.25, -30);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function revaluation(string $reference, int $status, float $weight, float $amount): int
    {
        return (int) DB::table('tbl_metal_revaluation')->insertGetId([
            'reference' => $reference,
            'date' => self::DATE,
            'branch' => 1,
            'status' => $status,
            'description' => '',
            'line_count' => 1,
            'old_gweight' => 10,
            'new_gweight' => 10 + $weight,
            'old_pweight' => 0,
            'new_pweight' => 0,
            'old_making' => 100,
            'new_making' => 100 + $amount,
            'weight_difference' => $weight,
            'amount_difference' => $amount,
            'creator' => 1,
            'created_at' => now(),
        ]);
    }

    public function test_the_section_totals_posted_revaluations_only(): void
    {
        $rows = Revaluations::rows([self::DATE, self::DATE], 'branch');

        $this->assertCount(3, $rows, 'two revaluations and the total row');
        $this->assertTrue($rows[0]['_draft']);
        $this->assertFalse($rows[1]['_draft']);

        $total = end($rows);
        $this->assertTrue($total['_total']);
        $this->assertStringContainsString(number_format(-2.25, Revaluations::weightAccuracy()), $total['weight_difference']);
        $this->assertStringContainsString(number_format(-30, Revaluations::amountAccuracy()), $total['amount_difference']);
    }

    public function test_the_classic_page_lists_revaluations_with_view_and_draft_only_edit(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)->get('/dailyreport?fromdate='.date('d/m/Y', strtotime(self::DATE)))
            ->assertOk()
            ->assertSee('Metal Revaluations')
            ->assertSee('RV-DR-DRAFT')
            ->assertSee('RV-DR-POSTED')
            ->assertSee(url('/viewmetalrevaluation?id='.$this->draftId), false)
            ->assertSee(url('/viewmetalrevaluation?id='.$this->postedId), false)
            ->assertSee(url('/metalrevaluation?id='.$this->draftId), false)
            ->assertDontSee(url('/metalrevaluation?id='.$this->postedId), false);
    }

    public function test_the_panel_section_offers_view_and_draft_only_edit(): void
    {
        $this->actingAs(User::where('role', 1)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(Revaluations::class, ['pageFilters' => ['fromdate' => self::DATE, 'branch' => 0]])
            ->assertSee('RV-DR-DRAFT')
            ->assertSee(MetalRevaluationResource::getUrl('view', ['record' => $this->draftId]), false)
            ->assertSee(MetalRevaluationResource::getUrl('view', ['record' => $this->postedId]), false)
            // the panel's own edit page of the draft, no longer the classic /metalrevaluation?id=
            ->assertSee(MetalRevaluationResource::getUrl('edit', ['record' => $this->draftId]), false)
            ->assertDontSee(MetalRevaluationResource::getUrl('edit', ['record' => $this->postedId]), false)
            ->assertDontSee(url('/metalrevaluation?id='), false);
    }
}
