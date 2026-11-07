<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** VAT codes list (new, no legacy file): code, name, rate, number of items, edit, delete (disabled while items use it). */
class ViewvatcodesController extends PageController
{
    public function index(Request $request)
    {
        $rows = DB::table('tbl_vat_code as v')
            ->leftJoin('tbl_item as i', 'i.vat_code_id', '=', 'v.id')
            ->groupBy('v.id', 'v.code', 'v.name', 'v.rate')
            ->orderBy('v.code')
            ->select('v.id', 'v.code', 'v.name', 'v.rate', DB::raw('count(i.id) as items'))
            ->get();

        return view('pages.viewvatcodes', compact('rows'));
    }
}
