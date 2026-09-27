<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Attachments (orders, expenses, bills, parties, currency/metal transactions,
 * invoices). Files live in storage/app/attachments/<type>/<record id>/.
 * Port of downloadattachment.php and the upload handler of modals/modalattachment.php.
 */
class AttachmentController extends Controller
{
    /** GET /downloadattachment?file=<id>/<name>&type=<1..7> */
    public function download(Request $request)
    {
        $file = urldecode((string) $request->input('file'));
        $folder = attachment_type_folder($request->input('type'));

        if (! $folder || $file === '' || str_contains($file, '..')) {
            abort(404);
        }

        $path = config('legacy.attachments_dir').'/'.$folder.'/'.$file;
        if (! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->download($path, basename($path));
    }

    /** POST /modals/modalattachment — upload one or more .pdf/.jpeg/.jpg/.png files. */
    public function upload(Request $request)
    {
        $folder = attachment_type_folder($request->input('attachmenttype'));
        $id = (int) $request->input('attachmentitemid');
        $files = $request->file('file', []);

        if (! $folder || $id <= 0 || empty($files)) {
            return swal_redirect('Please try again !', "Attachment(s) upload not complete ! \n Make sure the extension is .pdf, .jpeg, .jpg or .png ");
        }

        $dir = config('legacy.attachments_dir').'/'.$folder.'/'.$id;
        Storage::disk('local')->makeDirectory($dir);

        foreach ($files as $upload) {
            $ext = strtolower($upload->getClientOriginalExtension());
            if (! in_array($ext, ['pdf', 'jpeg', 'png', 'jpg'], true)) {
                return swal_redirect('Please try again !', "Attachment(s) upload not complete ! \n Make sure the extension is .pdf, .jpeg, .jpg or .png ");
            }
            $upload->storeAs($dir, $upload->getClientOriginalName(), 'local');
        }

        return back();
    }
}
