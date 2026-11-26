<?php

namespace App\Http\Controllers\Modals;

use App\Filament\Pages\TransferMetal;
use App\Http\Controllers\Controller;
use App\Support\Metal;
use App\Support\SaveAndNew;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

        // App\Support\Metal: the receiving branch must trade the metal of every item
        $ids = array_map('intval', (array) $request->input('itemdetailsidtransfermetalmultiple', []));
        $itemIds = DB::table('tbl_item_barcode')->whereIn('id', $ids)->pluck('item_id')->all();
        if (($untraded = Metal::untradedItems($tobranch, $itemIds)) !== []) {
            return swal_redirect('Please try again !', Metal::untradedMessage($tobranch, $untraded));
        }

        $result = TransferMetal::transferMultiple(
            (array) $request->input('itemdetailsidtransfermetalmultiple', []),
            $tobranch,
            $request->input('transfermetalmultipledate')
        );

        [$title, $text, $icon] = TransferMetal::multipleOutcome($result, $tobranch);

        // PORT-ERA ADDITION: Save & New — once something was transferred, back with the notice and the pop-up
        // opened again, empty; barcodes left out still get the (blocking) message. Nothing transferred:
        // the error as before, for both buttons.
        if ($result['created'] !== []) {
            $saveAndNew = SaveAndNew::redirect($request, url()->previous(), $title.' (to '.fetchbranchname($tobranch).')', '/viewtransfersmt', 'View list');
            if ($saveAndNew) {
                $saveAndNew->with(ModaltransfermetalController::REOPEN, 'transfermetalmultiplemodal');

                return $icon === 'success' ? $saveAndNew : $saveAndNew->with('swal', ['title' => $title, 'text' => $text, 'icon' => $icon]);
            }
        }

        return swal_redirect($title, $text, $icon);
    }
}
