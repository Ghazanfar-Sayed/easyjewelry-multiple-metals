<?php

namespace App\Http\Controllers;

use App\Support\Attachments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Attachments (orders, expenses, bills, parties, currency/metal transactions,
 * invoices, sales returns). Files live in storage/app/private/attachments/<type>/<record id>/
 * (App\Support\Attachments, shared with the Filament panel).
 * Port of downloadattachment.php and the upload handler of modals/modalattachment.php, plus the
 * panel download route /admin/download/attachment/<type>/<id>/<name>.
 */
class AttachmentController extends Controller
{
    /** GET /downloadattachment?file=<id>/<name>&type=<1..7> */
    public function download(Request $request)
    {
        $path = Attachments::path($request->input('type'), urldecode((string) $request->input('file')));

        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->download($path, basename($path));
    }

    /**
     * GET /admin/download/attachment/{type}/{id}/{name} (routes/filament-print.php): the panel's download
     * link. Same file as /downloadattachment; the user must be allowed the pages showing that type.
     */
    public function panelDownload(int $type, int $id, string $name)
    {
        abort_unless(Attachments::canAccess($type), 403);

        $path = Attachments::filePath($type, $id, $name);
        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->download($path, basename($path));
    }

    /** POST /modals/modalattachment — upload one or more .pdf/.jpeg/.jpg/.png files. */
    public function upload(Request $request)
    {
        $type = $request->input('attachmenttype');
        $id = (int) $request->input('attachmentitemid');
        $files = $request->file('file', []);

        if (! Attachments::dir($type, $id) || empty($files)) {
            return swal_redirect('Please try again !', "Attachment(s) upload not complete ! \n Make sure the extension is .pdf, .jpeg, .jpg or .png ");
        }

        foreach ($files as $upload) {
            try {
                Attachments::store($type, $id, $upload);
            } catch (InvalidArgumentException) {
                return swal_redirect('Please try again !', "Attachment(s) upload not complete ! \n Make sure the extension is .pdf, .jpeg, .jpg or .png ");
            }
        }

        return back();
    }
}
