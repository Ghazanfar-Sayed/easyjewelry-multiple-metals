<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of viewbarcodes.php — "Metal Barcodes" list (?id=item, ?type=1 for unavailable items).
 *
 * Added with the metal types: a Metal column (the item's metal) and a Metal filter (?metal=<metal
 * type id>, the metals the user's branch trades; every metal by default).
 */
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

        // ?metal=<id>: the barcodes of one metal's items (an unknown id = every metal)
        $metals = Metal::options($sessionbranch);
        $metal = $request->query('metal');
        $metal = is_numeric($metal) && isset($metals[(int) $metal]) ? (int) $metal : null;
        Metal::whereItemMetal($query, $metal);

        $barcodes = $query->get();
        $itemmetals = DB::table('tbl_item')->pluck('metal_type_id', 'id');
        $allmetals = Metal::options();

        // legacy ran "select date from <document> where id = ..." twice per row; fetch every
        // document date up front instead (one query per document table)
        $dates = [];
        foreach ($this->documentRefs($barcodes) as $table => $ids) {
            foreach (array_chunk(array_keys($ids), 1000) as $chunk) {
                $dates[$table] = ($dates[$table] ?? []) + DB::table($table)->whereIn('id', $chunk)->pluck('date', 'id')->all();
            }
        }
        $documentdate = fn (?string $table, $id) => $table ? (($dates[$table][(int) $id] ?? null) !== null ? (object) ['date' => $dates[$table][(int) $id]] : null) : null;

        $rows = [];

        // legacy kept these across iterations (no per-row reset)
        $tablename = null;
        $name = null;
        $nameout = null;
        $idout = null;

        foreach ($barcodes as $rowbarcode) {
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

            $rowbasedontype = $documentdate($tablename, $rowbarcode->in_ref_id);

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

            $rowbasedontypeout = $documentdate($tablename, $rowbarcode->out_ref_id);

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
                'metal' => Metal::label($itemmetals[(int) $rowbarcode->item_id] ?? null, $allmetals),
                'purity_display' => $purity_display,
                'branchname' => fetchbranchname($rowbarcode->branch),
                'dateout' => $dateout,
                'nameout' => $nameout,
                'idout' => $idout,
            ];
        }

        $currencyabb = fetchcurrencyabb(1);

        return view('pages.viewbarcodes', compact('rows', 'availables', 'weight_accuracy', 'amount_accuracy', 'currencyabb', 'metals', 'metal') + ['metalfilterid' => $id, 'metalfiltertype' => $type]);
    }

    /**
     * The document table => [id => true] pairs index() looks a date up in, following the
     * same carried-over $tablename as the render loop (an unknown type reuses the previous one).
     *
     * @return array<string, array<int, true>>
     */
    protected function documentRefs(iterable $barcodes): array
    {
        $in = [1 => 'tbl_bill', 3 => 'tbl_exchange_metal', 4 => 'tbl_opening', 5 => 'tbl_transfer_metal', 7 => 'tbl_sales_return'];
        $out = [2 => 'tbl_invoice', 3 => 'tbl_exchange_metal', 5 => 'tbl_transfer_metal', 6 => 'tbl_purchase_return'];

        $refs = [];
        $tablename = null;
        foreach ($barcodes as $rowbarcode) {
            $tablename = $in[(int) $rowbarcode->in_type] ?? $tablename;
            if ($tablename) {
                $refs[$tablename][(int) $rowbarcode->in_ref_id] = true;
            }
            $tablename = $out[(int) $rowbarcode->out_type] ?? $tablename;
            if ($tablename) {
                $refs[$tablename][(int) $rowbarcode->out_ref_id] = true;
            }
        }

        return $refs;
    }
}
