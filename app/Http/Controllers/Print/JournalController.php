<?php

namespace App\Http\Controllers\Print;

use App\Filament\Resources\Journals\JournalResource;
use App\Http\Controllers\Pages\JournalprintController;
use App\Services\JournalEntryService;
use App\Support\Legacy;

/**
 * /admin/print/journal/{id} — the printable journal voucher (port-era addition: the legacy app
 * had no journal print). {id} may be any row of the entry, exactly like the view page
 * (JournalEntryService::load()). Same sheet and same figures as the Classic /journalprint?id=:
 * the data comes from Pages\JournalprintController::data() and both render
 * print.partials.journal-voucher. Same checks as the Classic page: the journal.print permission
 * (the route twin of /journalprint) and the entry's branch.
 */
class JournalController extends PrintController
{
    public function show(int $id)
    {
        $entry = app(JournalEntryService::class)->load($id);
        abort_if($entry === null, 404);

        validatepermission(Legacy::sessionBranch(), $entry['branch']);

        $this->guard('journal.print', (object) ['creator' => $entry['creator']]);

        recordJournalAudit($entry['entry_no'], 'Printed', Legacy::userId());

        return view('print.journal', JournalprintController::data($entry) + [
            'backUrl' => JournalResource::getUrl('view', ['record' => $entry['entry_no']]),
        ]);
    }
}
