<?php

namespace App\Http\Controllers\Modals;

use App\Filament\Pages\TransferMetal;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Port of the POST handler (savetransfermetalmultiple) in modals/modaltransfermetalmultiple.php. The
 * save is shared with the Filament page; the legacy page simply re-rendered, which told the user nothing.
 */
class ModaltransfermetalmultipleController extends Controller
{
    public function store(Request $request)
    {
        if (! $request->has('savetransfermetalmultiple')) {
            return back();
        }

        $tobranch = (int) $request->input('tobranchtransfermetalmultiple');

        $result = TransferMetal::transferMultiple(
            (array) $request->input('itemdetailsidtransfermetalmultiple', []),
            $tobranch,
            $request->input('transfermetalmultipledate')
        );

        [$title, $text, $icon] = TransferMetal::multipleOutcome($result, $tobranch);

        return swal_redirect($title, $text, $icon);
    }
}
