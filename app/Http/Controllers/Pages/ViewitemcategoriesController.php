<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Item categories list (new, no legacy file): name, number of items, edit, delete (disabled while items use it). */
class ViewitemcategoriesController extends PageController
{
    public function index(Request $request)
    {
        $rows = DB::table('tbl_item_category as c')
            ->leftJoin('tbl_item as i', 'i.category_id', '=', 'c.id')
            ->groupBy('c.id', 'c.name')
            ->orderBy('c.name')
            ->select('c.id', 'c.name', DB::raw('count(i.id) as items'))
            ->get();

        return view('pages.viewitemcategories', compact('rows'));
    }
}
