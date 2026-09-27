<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewbarcodes.php — "Metal Barcodes" list (?id=item, ?type=1 for unavailable items). */
class ViewbarcodesController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        $id = (int) $request->query('id', 0);
        // legacy: item_id = item_id (all items) when no id given
        $idselector = ($id == 0) ? 'item_id' : $id;

        $type = (int) $request->query('type', 0);
        $availables = ($type == 0) ? 0 : 1;

        $branch = 0;

        $query = DB::table('tbl_item_barcode');
        branch_scope($query, 'item_id', $idselector);
        branch_scope($query, 'branch', $sessionbranch);
        $query->where('available', $availables);

        $rows = [];

        // legacy kept these across iterations (no per-row reset)
        $tablename = null;
        $name = null;
        $nameout = null;
        $idout = null;

        foreach ($query->get() as $rowbarcode) {
            $available = "<font color='red'><b>NO</b></font>";
            $location = 'Unspecified';

            if ((int) $rowbarcode->available == 0) {
                $available = "<font color='green'><b>YES</b></font>";

                if ((int) $rowbarcode->location != 0) {
                    $location = fetchlocationcode($rowbarcode->location);
                }
            }

            if ($rowbarcode->in_type == 1) {
                $tablename = 'tbl_bill';
                $name = 'Metal Purchase';
            } elseif ($rowbarcode->in_type == 3) {
                $tablename = 'tbl_exchange_metal';
                $name = 'Metal Exchange';
            } elseif ($rowbarcode->in_type == 4) {
                $tablename = 'tbl_opening';
                $name = 'Metal Opening';
            } elseif ($rowbarcode->in_type == 5) {
                $tablename = 'tbl_transfer_metal';
                $name = 'Metal Transfer';
            } elseif ($rowbarcode->in_type == 7) {
                $tablename = 'tbl_sales_return';
                $name = 'Metal Sales Return';
            }

            $rowbasedontype = $tablename
                ? DB::table($tablename)->select('date')->where('id', $rowbarcode->in_ref_id)->first()
                : null;

            if ($rowbarcode->out_type == 0) {
                $nameout = '-';
                $idout = '-';
            } elseif ($rowbarcode->out_type == 2) {
                $tablename = 'tbl_invoice';
                $nameout = 'Metal Invoice';
                $idout = $rowbarcode->out_ref_id;
            } elseif ($rowbarcode->out_type == 3) {
                $tablename = 'tbl_exchange_metal';
                $nameout = 'Metal Exchange';
                $idout = $rowbarcode->out_ref_id;
            } elseif ($rowbarcode->out_type == 5) {
                $tablename = 'tbl_transfer_metal';
                $nameout = 'Metal Transfer';
                $idout = $rowbarcode->out_ref_id;
            } elseif ($rowbarcode->out_type == 6) {
                $tablename = 'tbl_purchase_return';
                $nameout = 'Metal Purchase Return';
                $idout = $rowbarcode->out_ref_id;
            }

            $rowbasedontypeout = $tablename
                ? DB::table($tablename)->select('date')->where('id', $rowbarcode->out_ref_id)->first()
                : null;

            if ($rowbarcode->out_type == 0) {
                $dateout = '-';
            } else {
                $dateout = date('d/M/Y', strtotime((string) ($rowbasedontypeout->date ?? '')));
            }

            // Calculate Purity: P.Weight / G.Weight (with division-by-zero check)
            $purity_val = ($rowbarcode->gweight > 0) ? ($rowbarcode->pweight / $rowbarcode->gweight) : 0;
            $purity_formatted = number_format($purity_val, 3);

            // Highlight if Purity is greater than 1.000
            if ($purity_val > 1.000) {
                $purity_display = '<span class="badge bg-warning text-dark px-2 py-1" style="font-size: 95%;"><b>'.$purity_formatted.'</b></span>';
            } else {
                $purity_display = '<b>'.$purity_formatted.'</b>';
            }

            $indate = strtotime((string) ($rowbasedontype->date ?? ''));

            $rows[] = [
                'barcode' => $rowbarcode,
                'available' => $available,
                'location' => $location,
                'name' => $name,
                'indatesort' => $indate,
                'indate' => date('d/M/Y', $indate),
                'itemcode' => fetchitemcode($rowbarcode->item_id),
                'purity_display' => $purity_display,
                'branchname' => fetchbranchname($rowbarcode->branch),
                'dateout' => $dateout,
                'nameout' => $nameout,
                'idout' => $idout,
            ];
        }

        $currencyabb = fetchcurrencyabb(1);

        return view('pages.viewbarcodes', compact('rows', 'availables', 'weight_accuracy', 'amount_accuracy', 'currencyabb'));
    }
}
