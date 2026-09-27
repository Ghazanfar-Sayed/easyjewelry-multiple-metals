<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;

/** Port of blank.php — the AdminLTE "Blank Page" template. */
class BlankController extends PageController
{
    public function index(Request $request)
    {
        return view('pages.blank');
    }
}
