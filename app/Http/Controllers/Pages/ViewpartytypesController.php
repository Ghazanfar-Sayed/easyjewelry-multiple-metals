<?php

namespace App\Http\Controllers\Pages;

use App\Models\PartyType;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Party types list (new, no legacy file): name, flags, number of parties of the visible
 * branch(es), edit, delete (disabled for the built-in types and while any party uses the type).
 */
class ViewpartytypesController extends PageController
{
    public function index(Request $request)
    {
        $visible = branch_scope(DB::table('tbl_party'), 'branch', Legacy::sessionBranch())
            ->groupBy('type')->pluck(DB::raw('count(*)'), 'type');
        $used = DB::table('tbl_party')->distinct()->pluck('type')->map(fn ($t) => (int) $t)->all();

        $rows = [];
        foreach (PartyType::rows() as $type) {
            $id = (int) $type->id;
            $rows[] = (object) [
                'id' => $id,
                'name' => (string) $type->name,
                'is_partner' => (bool) $type->is_partner,
                'no_trn' => (bool) $type->no_trn,
                'parties' => (int) ($visible[$id] ?? 0),
                'builtin' => in_array($id, PartyType::BUILT_IN, true),
                'inuse' => in_array($id, $used, true),
            ];
        }

        return view('pages.viewpartytypes', compact('rows'));
    }
}
