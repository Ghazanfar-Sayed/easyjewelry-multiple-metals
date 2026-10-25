<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of barcodeitemsshow.php — barcode items of a bill/exchange/opening/sales return (?type=&id=). */
class BarcodeitemsshowController extends PageController
{
    /** Legacy type → [table, label, redirect url] mapping. */
    private function resolveType(int $type): array
    {
        $tablename = null;
        $name = null;
        $url = null;

        if ($type == 1 || $type == 11) {
            $tablename = 'tbl_bill';
            $name = 'Bill';
            $url = '/viewbills';
        } elseif ($type == 3 || $type == 33) {
            $tablename = 'tbl_exchange_metal';
            $name = 'Exchange';
            $url = '/viewexchangesem';
        } elseif ($type == 4 || $type == 44) {
            $tablename = 'tbl_opening';
            $name = 'Opening';
            $url = '/viewopeningsm';
        } elseif ($type == 7 || $type == 77) {
            $tablename = 'tbl_sales_return';
            $name = 'Sales Return';
            $url = '/viewsalesreturns';
        }

        return [$tablename, $name, $url];
    }

    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $type = (int) $request->query('type', 0);
        $id = (int) $request->query('id', 0);

        [$tablename, $name, $url] = $this->resolveType($type);

        $rowbasedontype = $tablename ? DB::table($tablename)->where('id', $id)->first() : null;

        $branch = $rowbasedontype->branch ?? null;

        validatepermission($sessionbranch, $branch);

        $distinctsubdetails = DB::table('tbl_item_barcode')
            ->where('in_type', $type)
            ->where('in_ref_id', $id)
            ->distinct()
            ->pluck('in_ref_details_id');

        $locationoptions = fetchselectoption('tbl_location', 'id', 'code');

        $groups = [];
        foreach ($distinctsubdetails as $in_ref_details_id) {
            $count = 0;
            $tgweight = 0;
            $rows = [];
            $rowgweight = null;

            $subdetails = DB::table('tbl_item_barcode')
                ->where('in_type', $type)
                ->where('in_ref_id', $id)
                ->where('in_ref_details_id', $in_ref_details_id)
                ->get();

            foreach ($subdetails as $rowsubdetails) {
                $rowitemcode = DB::table('tbl_item')->where('id', $rowsubdetails->item_id)->first();
                $rowlocationcode = DB::table('tbl_location')->where('id', $rowsubdetails->location)->first();

                $count++;
                $tgweight = $tgweight + $rowsubdetails->gweight;

                $readonly = '';
                if ((int) $rowsubdetails->available == 1) {
                    $readonly = "tabindex='-1' readonly";
                }

                $rows[] = [
                    'sub' => $rowsubdetails,
                    'item' => $rowitemcode,
                    'locationcode' => $rowlocationcode->code ?? '',
                    'count' => $count,
                    'readonly' => $readonly,
                ];

                $rowgweight = $tablename
                    ? DB::table($tablename.'_details')->where('id', $rowsubdetails->in_ref_details_id)->first()
                    : null;
            }

            $groups[] = [
                'rows' => $rows,
                'tgweight' => $tgweight,
                'detailgweight' => $rowgweight->gweight ?? '',
            ];
        }

        return view('pages.barcodeitemsshow', compact('type', 'id', 'name', 'rowbasedontype', 'groups', 'locationoptions'));
    }

    public function store(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $type = (int) $request->query('type', 0);
        $id = (int) $request->query('id', 0);

        [$tablename, $name, $url] = $this->resolveType($type);

        $rowbasedontype = $tablename ? DB::table($tablename)->where('id', $id)->first() : null;
        $branch = $rowbasedontype->branch ?? null;
        validatepermission($sessionbranch, $branch);

        if ($request->has('savebarcodeitemsshow')) {
            $ids = (array) $request->input('itemsubdetailid', []);
            $gweights = (array) $request->input('itemsubdetailgweight', []);
            $gweighttags = (array) $request->input('itemsubdetailgweighttag', []);
            $remarks = (array) $request->input('itemsubdetailremarks', []);
            $locations = (array) $request->input('itemsubdetaillocation', []);
            $userid = Legacy::userId();

            // PORT-ERA ADDITION: gold ledger (README "Gold ledger") — keep on re-port. The pieces' gross weights
            // split the document's making, so the document is reposted.
            $ledgerType = match ($tablename) {
                'tbl_bill' => SourceType::BILL,
                'tbl_exchange_metal' => SourceType::EXCHANGE,
                'tbl_sales_return' => SourceType::SALES_RETURN,
                'tbl_opening' => SourceType::OPENING,
                default => null,
            };

            DB::transaction(function () use ($ids, $gweights, $gweighttags, $remarks, $locations, $userid, $ledgerType, $id) {
                $batch = 1;

                $rowbatch = DB::table('tbl_location_change')->orderByDesc('batch')->limit(1)->first();
                if ($rowbatch) {
                    $batch = $rowbatch->batch + 1;
                }

                for ($i = 0; $i < count($ids); $i++) {
                    $subid = (int) $ids[$i];
                    $newlocation = $locations[$i] ?? 0;

                    $rowoldlocation = DB::table('tbl_item_barcode')->where('id', $subid)->first();

                    if (($rowoldlocation->location ?? null) != $newlocation) {
                        DB::table('tbl_location_change')->insert([
                            'batch' => $batch,
                            'date' => date('Y-m-d'),
                            'barcode' => $subid,
                            'from_location' => $rowoldlocation->location ?? null,
                            'to_location' => $newlocation,
                            'creator' => $userid,
                        ]);
                    }

                    DB::table('tbl_item_barcode')->where('id', $subid)->update([
                        'gweight' => $gweights[$i] ?? 0,
                        'gweighttag' => $gweighttags[$i] ?? 0,
                        'remarks' => $remarks[$i] ?? '',
                        'location' => $newlocation,
                    ]);

                    DB::table('tbl_item_barcode')->where('id', $subid)->update([
                        'pweight' => DB::raw('gweight * purity'),
                    ]);
                }

                recordLocationChangeAudit($batch, 'Added', $userid);

                // PORT-ERA ADDITION: gold ledger (README "Gold ledger") — keep on re-port
                if ($ledgerType !== null) {
                    GoldLedger::sync($ledgerType, $id);
                }
            });

            return redirect($url ?? '/');
        }

        return back();
    }
}
