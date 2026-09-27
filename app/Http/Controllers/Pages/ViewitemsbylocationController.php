<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewitemsbylocation.php — available barcodes stored in one location (?id=location, 0 = unspecified). */
class ViewitemsbylocationController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $id = (int) $request->query('id', 0);

        $query = DB::table('tbl_item_barcode')->where('location', $id);
        branch_scope($query, 'branch', $sessionbranch);
        $query->where('available', 0);

        $rowlocationcode = DB::table('tbl_location')->where('id', $id)->first();

        $location = $rowlocationcode->code ?? null;

        $rows = [];

        // legacy kept these across iterations (no per-row reset)
        $tablename = null;
        $name = null;
        $nameout = null;
        $idout = null;

        foreach ($query->get() as $rowbarcode) {
            $rowitemcode = DB::table('tbl_item')->where('id', $rowbarcode->item_id)->first();

            $available = "<font color='red'><b>NO</b></font>";
            $location = '-';

            if ((int) $rowbarcode->available == 0) {
                $available = "<font color='green'><b>YES</b></font>";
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
            }

            $rowbasedontype = $tablename
                ? DB::table($tablename)->where('id', $rowbarcode->in_ref_id)->first()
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
            }

            $rowbasedontypeout = $tablename
                ? DB::table($tablename)->where('id', $rowbarcode->out_ref_id)->first()
                : null;

            if ($rowbarcode->out_type == 0) {
                $dateout = '-';
            } else {
                $dateout = date('d/M/Y', strtotime((string) ($rowbasedontypeout->date ?? '')));
            }

            $indate = strtotime((string) ($rowbasedontype->date ?? ''));

            $rows[] = [
                'barcode' => $rowbarcode,
                'itemcode' => $rowitemcode->item_code ?? '',
                'available' => $available,
                'location' => $location,
                'name' => $name,
                'indatesort' => $indate,
                'indate' => date('d/M/Y', $indate),
                'branchname' => fetchbranchname($rowbarcode->branch),
                'dateout' => $dateout,
                'nameout' => $nameout,
                'idout' => $idout,
            ];
        }

        return view('pages.viewitemsbylocation', compact('rows', 'rowlocationcode', 'weight_accuracy'));
    }
}
