<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;

/**
 * Port of partybalances1.php.
 *
 * The legacy file is EMPTY (0 bytes): requesting it produced a blank 200 response
 * with no HTML at all (it never included includes/header.php). This port
 * reproduces exactly that — an empty body. resources/views/pages/partybalances1.blade.php
 * is kept as an (unused) empty print view for completeness.
 */
class Partybalances1Controller extends PageController
{
    public function index(Request $request)
    {
        return response('', 200)->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
