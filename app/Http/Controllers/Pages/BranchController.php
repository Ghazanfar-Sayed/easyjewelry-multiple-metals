<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of branch.php — per-branch stock summary grouped by karat (?branch=N, &show_zero=1). */
class BranchController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $branch = (int) $request->query('branch', 0);
        validatepermission($sessionbranch, $branch);

        // Check if show_zero parameter is active
        $show_zero = $request->query('show_zero') !== null && $request->query('show_zero') == 1;

        // Fetch items ordered by karat
        $items = DB::table('tbl_item')->orderBy('karat')->orderBy('id')->get();

        $rowbranch = DB::table('tbl_branch')->where('id', $branch)->first();

        // Pre-process items into Karat groups for single-page dynamic grouping
        $grouped_items = [];
        foreach ($items as $rowitem) {
            $quantity = 0;
            $gweight = 0;
            $pweight = 0;
            $viewtd = '<td></td>';

            if ((int) $rowitem->barcodeable == 1) {
                $rowsubdetails = DB::table('tbl_item_barcode')
                    ->where('available', 0)
                    ->where('branch', $branch)
                    ->where('item_id', $rowitem->id)
                    ->selectRaw('SUM(pweight) AS tpweight, SUM(gweight) AS tgweight, COUNT(id) AS tquantity')
                    ->first();

                $quantity = $rowsubdetails->tquantity ?? 0;
                $gweight = $rowsubdetails->tgweight ?? 0;
                $pweight = $rowsubdetails->tpweight ?? 0;

                $viewtd = '<td align="center"><a type="button" class="btn btn-primary btn-sm" href="'.url('/viewbarcodes?id='.$rowitem->id).'"><i class="fas fa-eye"></i></a></td>';
            } elseif ((int) $rowitem->barcodeable == 2) {
                [$quantity, $gweight, $pweight, $disabled] = fetchavailabilitynonbarcodes($rowitem->id, $branch);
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
            $rowitem->view_td = $viewtd;
            $rowitem->barcoding_status = checkbarcodingstatusbyitemid($rowitem->id);

            $grouped_items[$rowitem->karat][] = $rowitem;
        }

        return view('pages.branch', compact('branch', 'show_zero', 'rowbranch', 'grouped_items', 'weight_accuracy'));
    }
}
