<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Port of vieworders.php — "Orders" list with status selector and attachments. */
class ViewordersController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $rows = [];
        foreach (branch_scope(DB::table('tbl_order'), 'branch', $sessionbranch)->get() as $roworder) {
            // legacy: count(glob("attachments/orders/<id>/*"))
            $attachmentcount = $this->attachmentCount('orders', $roworder->id);

            $attachmentbtncolor = 'secondary';
            if ($attachmentcount > 0) {
                $attachmentbtncolor = 'success';
            }

            $rows[] = [
                'order' => $roworder,
                'attachmentcount' => $attachmentcount,
                'attachmentbtncolor' => $attachmentbtncolor,
            ];
        }

        return view('pages.vieworders', compact('rows'));
    }

    /** Number of files stored for a record (attachments/<folder>/<id>/*). */
    private function attachmentCount(string $folder, int|string $id): int
    {
        return count(Storage::disk('local')->files(config('legacy.attachments_dir').'/'.$folder.'/'.$id));
    }
}
