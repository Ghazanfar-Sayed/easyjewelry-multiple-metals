<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of changelocationhistorybyinventory.php — location change log of one location (?id=location&fromdate=&todate=). */
class ChangelocationhistorybyinventoryController extends PageController
{
    public function index(Request $request)
    {
        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        $getid = $request->query('id');
        if ($getid === null || $getid === '' || $getid == 0) {
            $id = 'inventory';
        } else {
            $id = (int) $getid;
        }

        $query = DB::table('tbl_location_change')
            ->whereBetween('date', [$fromdate, $todate]);

        if (is_numeric($id)) {
            $query->where(function ($q) use ($id) {
                $q->where('from_location', $id)->orWhere('to_location', $id);
            });
        } else {
            // legacy "from_location=inventory" was an invalid SQL column reference: no rows
            $query->whereRaw('0 = 1');
        }

        $query->orderByDesc('date')->orderByDesc('batch');

        $rows = [];
        foreach ($query->get() as $rowchangelocation) {
            $from_location = 'Unspecified';
            $to_location = 'Unspecified';

            if ((int) $rowchangelocation->from_location != 0) {
                $from_location = fetchlocationcode($rowchangelocation->from_location);
            }

            if ((int) $rowchangelocation->to_location != 0) {
                $to_location = fetchlocationcode($rowchangelocation->to_location);
            }

            $rowout = DB::selectOne('
                          SELECT COUNT(lc.id) AS totalout
                          FROM tbl_location_change lc
                          WHERE lc.batch <= ?
                            AND lc.from_location = ?
                            AND EXISTS (
                                SELECT 1
                                FROM tbl_item_barcode ib
                                WHERE ib.barcode = lc.barcode
                                  AND ib.available = 0
                            )
                          ', [$rowchangelocation->batch, $id]);

            $rowin = DB::selectOne('
                          SELECT COUNT(lc.id) AS totalin
                          FROM tbl_location_change lc
                          WHERE lc.batch <= ?
                            AND lc.to_location = ?
                            AND EXISTS (
                                SELECT 1
                                FROM tbl_item_barcode ib
                                WHERE ib.barcode = lc.barcode
                                  AND ib.available = 0
                            )
                          ', [$rowchangelocation->batch, $id]);

            $rows[] = [
                'change' => $rowchangelocation,
                'date' => date('d/M/Y', strtotime((string) $rowchangelocation->date)),
                'creator' => fetchusername($rowchangelocation->creator),
                'quantity' => (int) ($rowin->totalin ?? 0) - (int) ($rowout->totalout ?? 0),
                'from_location' => $from_location,
                'to_location' => $to_location,
            ];
        }

        $locationcode = fetchlocationcode($id);

        return view('pages.changelocationhistorybyinventory', [
            'rows' => $rows,
            'id' => $id,
            'locationcode' => $locationcode,
            'getfromdate' => (string) $request->query('fromdate', ''),
            'gettodate' => (string) $request->query('todate', ''),
        ]);
    }
}
