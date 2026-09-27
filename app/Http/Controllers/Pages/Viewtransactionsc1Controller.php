<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;

/**
 * Port of viewtransactionsc1.php — currency transactions list fed by the
 * /ajax/ajaxviewtransactionsc1 DataTables endpoint.
 *
 * The legacy file prepared a "select * from tbl_transaction_currency" query
 * whose rows were never used (the table is filled by AJAX), so it is not repeated here.
 */
class Viewtransactionsc1Controller extends PageController
{
    public function index(Request $request)
    {
        return view('pages.viewtransactionsc1');
    }
}
