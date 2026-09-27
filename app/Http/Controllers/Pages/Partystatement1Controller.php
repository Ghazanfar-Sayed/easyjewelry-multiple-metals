<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;

/**
 * Port of partystatement1.php — the compact (pure weight + amount, DR/CR, jsPDF export) party statement.
 * The ledger rows are identical to partystatement.php, so they come from PartystatementController.
 */
class Partystatement1Controller extends PartystatementController
{
    public function index(Request $request)
    {
        $data = $this->statement($request);

        return view('pages.partystatement1', $data);
    }
}
