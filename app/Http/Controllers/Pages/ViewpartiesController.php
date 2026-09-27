<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Port of viewparties.php — "Parties" list grouped by type, with attachments. */
class ViewpartiesController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $role = Legacy::role();

        $rows = [];

        foreach (branch_scope(DB::table('tbl_party'), 'branch', $sessionbranch)->get() as $rowparty) {
            $type = 'Retail';
            if ($rowparty->type == 2) {
                $type = 'Business';
            } elseif ($rowparty->type == 3) {
                $type = 'Partners';
            } elseif ($rowparty->type == 4) {
                $type = 'Equities';
            } elseif ($rowparty->type == 5) {
                $type = 'Online';
            }

            $disabled = '';
            if (validatedeleteparty($rowparty->id) == 1) {
                $disabled = 'disabled';
            }

            $disabledsalesman = '';
            if ($role == 2) {
                $disabledsalesman = 'disabled';
            }

            // legacy: count(glob("attachments/parties/<id>/*"))
            $attachmentcount = count(Storage::disk('local')->files(config('legacy.attachments_dir').'/parties/'.$rowparty->id));

            $attachmentbtncolor = 'secondary';
            if ($attachmentcount > 0) {
                $attachmentbtncolor = 'success';
            }

            $rows[] = [
                'party' => $rowparty,
                'type' => $type,
                'disabled' => $disabled,
                'disabledsalesman' => $disabledsalesman,
                'attachmentcount' => $attachmentcount,
                'attachmentbtncolor' => $attachmentbtncolor,
            ];
        }

        return view('pages.viewparties', compact('rows'));
    }
}
