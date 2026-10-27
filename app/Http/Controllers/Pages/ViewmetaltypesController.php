<?php

namespace App\Http\Controllers\Pages;

use App\Models\MetalType;
use App\Support\Metal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Metal types list (new, no legacy file): name, rate, number of items and branches, edit, delete
 * (disabled for Gold and while the type is in use, MetalType::inUse()).
 */
class ViewmetaltypesController extends PageController
{
    public function index(Request $request)
    {
        $items = DB::table('tbl_item')->groupBy('metal_type_id')->pluck(DB::raw('count(*)'), 'metal_type_id');
        $branches = DB::table('tbl_branch_metal_type')->groupBy('metal_type_id')->pluck(DB::raw('count(*)'), 'metal_type_id');

        $rows = collect(Metal::all())->map(fn ($metal) => (object) [
            'id' => $metal->id,
            'name' => $metal->name,
            'rate' => $metal->rate,
            'gold' => $metal->id === Metal::GOLD,
            'items' => (int) ($items[$metal->id] ?? 0),
            'branches' => (int) ($branches[$metal->id] ?? 0),
            'inuse' => MetalType::inUse($metal->id),
        ])->values();

        return view('pages.viewmetaltypes', compact('rows'));
    }
}
