<?php

namespace Tests\Concerns;

use App\Filament\Pages\Reports\BalanceSheet;
use App\Filament\Pages\Reports\PartyStatement;
use App\Services\MetalLedgerService;
use App\Services\MetalPosition;
use App\Services\OpeningBalanceReports;
use App\Services\OpeningBalances;
use App\Services\PartyBalanceService;
use App\Services\StockLedgerService;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\Metal;
use Illuminate\Support\Facades\DB;

/**
 * Every figure a metal opening feeds, in one array, so a test can prove that a change to how
 * openings post (Fix / Unfix / Hedge) leaves the existing data exactly where it was: the Trial
 * Balance (with its General Ledger rows and per-branch), every metal sheet, the balance and metal
 * balances of every party, the Party Statement of every shareholder, the Stock Ledger (every metal
 * tab), the Opening Balances register / analysis and its six reports, the metal position of the
 * openings and the Balance Sheet. Floats are rounded to 6 decimals so a re-ordered sum is not a change.
 */
final class OpeningFigures
{
    /** @return array<string, mixed> */
    public static function collect(): array
    {
        BalanceCache::flush();
        $figures = [];
        $branches = array_merge([null], DB::table('tbl_opening')->distinct()->pluck('branch')->map(fn ($b) => (int) $b)->all());

        foreach ($branches as $branch) {
            $key = $branch ?? 'all';
            $figures['tb'][$key] = app(TrialBalanceService::class)->build(null, null, $branch, true, false, true);
            foreach (array_keys(Metal::options()) as $metal) {
                $sheet = app(MetalLedgerService::class)->build($metal, null, null, $branch);
                $figures['metal'][$key][$metal] = ['rows' => $sheet['rows'], 'totals' => $sheet['totals'], 'closing' => $sheet['closing']];
            }
            $figures['metal_openings'][$key] = MetalPosition::metalOpenings($branch);
        }
        $figures['ledger'] = app(TrialBalanceService::class)->ledger(null, null, null, true)['accounts'];

        $parties = DB::table('tbl_party')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $figures['balances'] = PartyBalanceService::balances($parties);
        $figures['metal_balances'] = PartyBalanceService::metalBalances($parties);

        $shareholders = DB::table('tbl_opening')->where('from_party', '!=', 0)->distinct()->pluck('from_party')->map(fn ($id) => (int) $id)->all();
        foreach ($shareholders as $party) {
            $statement = PartyStatement::build($party, null, null);
            unset($statement['generated_at']);
            $figures['statement'][$party] = self::strip($statement);
        }

        foreach (array_merge([null], array_keys(Metal::options())) as $metal) {
            $summary = (new StockLedgerService)->summary(null, null, null, ['metal' => $metal]);
            $figures['stock'][$metal ?? 'all'] = ['rows' => $summary['rows'], 'totals' => $summary['totals']];
        }

        $service = new OpeningBalances(null);
        $figures['opening_entries'] = $service->entries();
        $analysis = $service->analysis(null, []);
        unset($analysis['recent']);
        $figures['opening_analysis'] = $analysis;

        $reports = new OpeningBalanceReports(null);
        foreach (array_keys(OpeningBalances::REPORTS) as $slug) {
            $figures['opening_reports'][$slug] = array_intersect_key($reports->report($slug), ['rows' => true, 'notes' => true]);
        }
        foreach (array_keys(Metal::options()) as $metal) {
            $figures['opening_reports']['opening-stock-'.$metal] = (new OpeningBalanceReports(null))->report('opening-stock', $metal)['rows'];
        }

        $figures['balance_sheet'] = (new BalanceSheet)->build(null, null);

        return self::round($figures);
    }

    /** Keys whose value is markup, a link or a clock, not a figure. */
    private static function strip(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $out = [];
        foreach ($value as $k => $v) {
            if (in_array($k, ['edit', 'edit_url', 'url', 'link'], true)) {
                continue;
            }
            $out[$k] = self::strip($v);
        }

        return $out;
    }

    private static function round(mixed $value): mixed
    {
        if (is_float($value)) {
            $r = round($value, 6);

            return $r == 0.0 ? 0.0 : $r;
        }
        if ($value instanceof \Stringable) {
            return (string) $value;
        }
        if (is_object($value)) {
            $value = (array) $value;
        }
        if (is_array($value)) {
            return array_map(fn ($v) => self::round($v), $value);
        }

        return $value;
    }
}
