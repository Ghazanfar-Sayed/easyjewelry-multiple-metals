<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalTabs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of branch.php — per-branch stock summary grouped by karat (?branch=N, &show_zero=1),
 * with the Total Making column, the purity of every karat group and the
 * "Check Purity Accuracy" modal of the newer legacy file.
 *
 * Added with the metal types: a tab per metal the branch trades (?metal=, App\Support\MetalTabs, no
 * "All metals": grams of different metals are never added), each tab listing that metal's items only,
 * grouped by karat (a fineness such as 925 for any other metal) with that metal's grand total. The
 * purity check compares a Gold group with EXPECTED_PURITY and any other metal's group with the
 * standard purity of its items (purityStatus()); it is skipped when they have none.
 */
class BranchController extends PageController
{
    /** Legacy $expected_purity_map: the standard purity of each karat group. */
    public const EXPECTED_PURITY = [
        '18' => 0.750,
        '21' => 0.880,
        '22' => 0.920,
        '24-995' => 1.000,
        '24-999' => 1.000,
        '24-9999' => 1.000,
    ];

    /** Legacy: round($k_purity, 3) == round($expected_purity_map[trim($karat)], 3); unknown karats never match. */
    public static function purityMatches(string|int|null $karat, float $purity): bool
    {
        $karat_trimmed = trim((string) $karat);

        if (! isset(self::EXPECTED_PURITY[$karat_trimmed])) {
            return false;
        }

        return round($purity, 3) == round(self::EXPECTED_PURITY[$karat_trimmed], 3);
    }

    /**
     * The purity check of one karat group: Gold against EXPECTED_PURITY (purityMatches()), any other
     * metal against $expected — the standard purity of the group's items, weighted by gross weight;
     * null (no check) when that metal's items have none.
     */
    public static function purityStatus(int $metal, string|int|null $karat, float $purity, ?float $expected = null): ?bool
    {
        if ($metal === Metal::GOLD) {
            return self::purityMatches($karat, $purity);
        }

        if ($expected === null || $expected <= 0) {
            return null;
        }

        return round($purity, 3) == round($expected, 3);
    }

    /** The name of a karat group: "Karat 22" for Gold, "Fineness 925" (or "No fineness") for any other metal. */
    public static function groupLabel(int $metal, string|int|null $karat): string
    {
        $karat = trim((string) $karat);

        if ($metal === Metal::GOLD) {
            return 'Karat '.$karat;
        }

        return $karat === '' ? 'No fineness' : 'Fineness '.$karat;
    }

    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        $branch = (int) $request->query('branch', 0);
        validatepermission($sessionbranch, $branch);

        // Check if show_zero parameter is active
        $show_zero = $request->query('show_zero') !== null && $request->query('show_zero') == 1;

        // the metal tabs (one per metal the branch trades) and the open tab's metal
        $metalTabs = MetalTabs::make($branch, $request->query('metal'));
        $metal = $metalTabs->metal() ?? Metal::GOLD;

        // Fetch items ordered by karat (the open metal's items only)
        $items = Metal::whereMetal(DB::table('tbl_item'), $metal)->orderBy('karat')->orderBy('id')->get();

        $rowbranch = DB::table('tbl_branch')->where('id', $branch)->first();

        // Pre-process items into Karat groups for single-page dynamic grouping
        $grouped_items = [];
        foreach ($items as $rowitem) {
            $quantity = 0;
            $gweight = 0;
            $pweight = 0;
            $totalmaking = 0;
            $viewtd = '<td></td>';

            if ((int) $rowitem->barcodeable == 1) {
                // Legacy ran a second query and added unitmaking × gweight of every
                // available barcode in PHP; SUM(unitmaking * gweight) is the same total.
                $rowsubdetails = DB::table('tbl_item_barcode')
                    ->where('available', 0)
                    ->where('branch', $branch)
                    ->where('item_id', $rowitem->id)
                    ->selectRaw('SUM(pweight) AS tpweight, SUM(gweight) AS tgweight, COUNT(id) AS tquantity, SUM(unitmaking * gweight) AS tmaking')
                    ->first();

                $quantity = $rowsubdetails->tquantity ?? 0;
                $gweight = $rowsubdetails->tgweight ?? 0;
                $pweight = $rowsubdetails->tpweight ?? 0;
                $totalmaking = (float) ($rowsubdetails->tmaking ?? 0);

                $viewtd = '<td align="center"><a type="button" class="btn btn-primary btn-sm" href="'.url('/viewbarcodes?id='.$rowitem->id).'"><i class="fas fa-eye"></i></a></td>';
            } elseif ((int) $rowitem->barcodeable == 2) {
                [$quantity, $gweight, $pweight, $disabled] = fetchavailabilitynonbarcodes($rowitem->id, $branch);
                // Non-barcoded stock carries a making rate of its own now
                // (tbl_item_nonbarcode.unitmaking, set by purchases/openings and re-stated by a
                // metal revaluation), so this is no longer always zero. The rate is multiplied by
                // the weight THIS PAGE prints rather than taken off the balance table, so the row
                // stays internally consistent: making / gweight is a rate a reader can look up.
                // With no rate set it is 0, exactly as before. Twin: Filament BranchStock.
                $totalmaking = round(fetchnonbarcodemakingrate($rowitem->id, $branch) * (float) $gweight, (int) cfg('amount_accuracy', 2));
                $viewtd = '<td align="center"><a type="button" class="btn btn-primary btn-sm" href="'.url('/viewnonbarcodes?id='.$rowitem->id.'&branch='.$branch).'"><i class="fas fa-eye"></i></a></td>';
            }

            // Filter logic based on show_zero state
            if ($show_zero) {
                // When Show Zero is active, ONLY show items with zero weights (skip non-zero)
                if (floatval($gweight) != 0 || floatval($pweight) != 0) {
                    continue;
                }
            } else {
                // By default, hide items with zero weights (skip zero)
                if (floatval($gweight) == 0 && floatval($pweight) == 0) {
                    continue;
                }
            }

            $rowitem->calc_qty = $quantity;
            $rowitem->calc_gweight = $gweight;
            $rowitem->calc_pweight = $pweight;
            $rowitem->calc_totalmaking = $totalmaking;
            $rowitem->view_td = $viewtd;
            $rowitem->barcoding_status = checkbarcodingstatusbyitemid($rowitem->id);

            $grouped_items[$rowitem->karat][] = $rowitem;
        }

        // Karat subtotals + purity (legacy computed these while echoing the table; the
        // same figures feed the karat total rows and the Purity Accuracy modal).
        $karat_totals = [];
        $grand = ['qty' => 0, 'gweight' => 0, 'pweight' => 0, 'totalmaking' => 0];

        foreach ($grouped_items as $karat => $items_in_karat) {
            $k = ['qty' => 0, 'gweight' => 0, 'pweight' => 0, 'totalmaking' => 0];

            // another metal's group is checked against its items' standard purity, by gross weight
            $standard = 0.0;
            $standardWeight = 0.0;

            foreach ($items_in_karat as $item) {
                $k['qty'] += $item->calc_qty;
                $k['gweight'] += $item->calc_gweight;
                $k['pweight'] += $item->calc_pweight;
                $k['totalmaking'] += $item->calc_totalmaking;

                if ((float) $item->standard_purity > 0) {
                    $standard += (float) $item->calc_gweight * (float) $item->standard_purity;
                    $standardWeight += (float) $item->calc_gweight;
                }
            }

            $k['purity'] = $k['gweight'] > 0 ? $k['pweight'] / $k['gweight'] : 0;
            $k['expected'] = $standardWeight > 0 ? $standard / $standardWeight : null;
            $k['is_match'] = self::purityStatus($metal, $karat, (float) $k['purity'], $k['expected']);
            $k['label'] = self::groupLabel($metal, $karat);

            foreach (['qty', 'gweight', 'pweight', 'totalmaking'] as $key) {
                $grand[$key] += $k[$key];
            }

            $karat_totals[$karat] = $k;
        }

        $grand['purity'] = $grand['gweight'] > 0 ? $grand['pweight'] / $grand['gweight'] : 0;

        return view('pages.branch', compact('branch', 'show_zero', 'rowbranch', 'grouped_items', 'karat_totals', 'grand', 'weight_accuracy', 'amount_accuracy', 'metalTabs'));
    }
}
