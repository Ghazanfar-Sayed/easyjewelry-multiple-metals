<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;

/** Port of viewlocations1.php — byte-for-byte identical to viewlocations.php. */
class Viewlocations1Controller extends ViewlocationsController
{
    public function index(Request $request)
    {
        return view('pages.viewlocations1', $this->buildData($request));
    }
}
