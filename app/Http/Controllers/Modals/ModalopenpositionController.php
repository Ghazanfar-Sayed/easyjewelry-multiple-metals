<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Metal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of the POST handler (saveopenposition) in modals/modalopenposition.php.
 *
 * Trading positions are Gold only (metal types): the form has no metal to pick, the row always
 * stores Metal::GOLD, and a post that asks for another metal (metalopenposition) is refused.
 */
class ModalopenpositionController extends Controller
{
    public function store(Request $request)
    {
        if (! self::goldOnly($request->input('metalopenposition'))) {
            return swal_redirect('Please try again !', self::GOLD_ONLY);
        }

        DB::table('tbl_position')->insert([
            'date' => todbdate($request->input('dateopenposition'), '1970-01-01'),
            'type' => (int) $request->input('typeopenposition'),
            'party' => (int) $request->input('partyopenposition'),
            'reference' => (string) $request->input('referenceopenposition', ''),
            'metalozrate' => (float) $request->input('metalozrateopenposition', 0),
            'quantity' => (float) $request->input('quantityopenposition', 0),
            'total' => (float) $request->input('totalopenposition', 0),
            'metal_type_id' => Metal::GOLD,
        ]);

        // legacy: header('Location: '.basename($_SERVER['REQUEST_URI']));
        return back();
    }

    public const GOLD_ONLY = 'Trading positions are Gold only.';

    /** Whether a submitted metal (none at all, or Gold) may open a position. */
    public static function goldOnly(mixed $metal): bool
    {
        return $metal === null || $metal === '' || (is_numeric($metal) && (int) $metal === Metal::GOLD);
    }
}
