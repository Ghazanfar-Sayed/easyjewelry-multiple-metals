<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of changelocationhistory.php — location change log per barcode (?fromdate=&todate=&id=barcode row id). */
class ChangelocationhistoryController extends PageController
{
    public function index(Request $request)
    {
        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        $getid = $request->query('id');
        if ($getid === null || $getid === '' || $getid == 0) {
            $id = 'barcode';
        } else {
            $id = (int) $getid;
        }

        $query = DB::table('tbl_location_change')
            ->whereBetween('date', [$fromdate, $todate]);
        branch_scope($query, 'barcode', $id);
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

            $rowsubdetails = DB::table('tbl_item_barcode')
                ->select('barcode', 'available')
                ->where('id', $rowchangelocation->barcode)
                ->first();
            if (($rowsubdetails->available ?? null) != 0) {
                continue;
            }

            $rows[] = [
                'change' => $rowchangelocation,
                'date' => date('d/M/Y', strtotime((string) $rowchangelocation->date)),
                'creator' => fetchusername($rowchangelocation->creator),
                'barcode' => $rowsubdetails->barcode ?? '',
                'from_location' => $from_location,
                'to_location' => $to_location,
            ];
        }

        $barcodeoptions = $this->getavailablestochangelocation(Legacy::branch());

        return view('pages.changelocationhistory', [
            'rows' => $rows,
            'id' => $id,
            'barcodeoptions' => $barcodeoptions,
            'getfromdate' => (string) $request->query('fromdate', ''),
            'gettodate' => (string) $request->query('todate', ''),
        ]);
    }

    /**
     * Port of getavailablestochangelocation($pdo,$branch) which the legacy app defined inside
     * modals/modalchangelocation.php (not a shared helper in this project).
     */
    private function getavailablestochangelocation(int|string|null $branch): string
    {
        $output = '';

        if ($branch == 0) {
            $branchquery = 'branch';
        } else {
            $branchquery = $branch;
        }

        $query = DB::table('tbl_item_barcode')->where('available', 0);
        branch_scope($query, 'branch', $branchquery);

        foreach ($query->get() as $rowavailablebarcodes) {
            $output .= '<option value="'.$rowavailablebarcodes->id.'">'.e($rowavailablebarcodes->barcode).' Item->'.e(fetchitemcode($rowavailablebarcodes->item_id)).' Location-> '.e(fetchlocationcode($rowavailablebarcodes->location)).'</option>';
        }

        return $output;
    }
}
