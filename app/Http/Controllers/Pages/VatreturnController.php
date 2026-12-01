<?php

namespace App\Http\Controllers\Pages;

use App\Services\VatReturnService;
use App\Support\FileDownloads;
use App\Support\Legacy;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The VAT 201 return (FTA plan F12, no legacy file): the same boxes as the panel's VAT Return page
 * (App\Filament\Pages\Reports\VatReturn), the documents behind a box (?box=), the hand-entered boxes and
 * adjustments saved as a draft, and "Mark as filed" (administrators) freezing the return.
 */
class VatreturnController extends PageController
{
    public function index(Request $request)
    {
        [$year, $period, $periods, $from, $to] = $this->period($request);
        $service = app(VatReturnService::class);
        $saved = $service->find($from, $to);
        $filed = ($saved->status ?? null) === 'filed';
        $live = $service->compute($from, $to, $service->manual($from, $to));
        $return = $filed ? json_decode($saved->boxes_json, true) + ['lines' => $live['lines'], 'warnings' => []] : $live;
        $box = array_key_exists((string) $request->query('box'), VatReturnService::BOXES) ? (string) $request->query('box') : null;

        $history = VatReturnService::history($saved); // FTA plan R1.7: the earlier filings of a reopened return

        return view('pages.vatreturn', compact('year', 'period', 'periods', 'from', 'to', 'saved', 'filed', 'return', 'box', 'history'));
    }

    public function store(Request $request)
    {
        [$year, $period, , $from, $to] = $this->period($request);
        $service = app(VatReturnService::class);
        $manual = (array) $request->input('manual', []);

        try {
            // FTA plan R1.7: reopen a filed return (administrators, their password and a reason)
            if ($request->has('reopen')) {
                if (Legacy::role() !== 1) {
                    return swal_redirect('Not allowed', 'Only an administrator can reopen a filed VAT return.');
                }
                $service->reopen($from, $to, Legacy::userId(), (string) $request->input('reopen_password'), (string) $request->input('reopen_reason'));

                return swal_redirect('VAT return reopened', 'The period is unlocked. The FTA still has the figures as filed: correct the books, then mark it as filed again.', 'success', '/vatreturn?year='.$year.'&period='.$period);
            }
            if ($request->has('markfiled')) {
                if (Legacy::role() !== 1) {
                    return swal_redirect('Not allowed', 'Only an administrator can mark a VAT return as filed.');
                }
                $filedOn = todbdate($request->input('filed_on'));
                $reference = trim((string) $request->input('fta_reference'));
                if ($filedOn === null || $reference === '') {
                    return swal_redirect('Please try again !', 'Enter the date it was filed and the FTA reference.');
                }
                $service->markFiled($from, $to, $manual, $filedOn, $reference, Legacy::userId());
            } else {
                $service->saveDraft($from, $to, $manual, Legacy::userId());
            }
        } catch (RuntimeException $e) {
            return swal_redirect('Please try again !', $e->getMessage());
        }

        return redirect('/vatreturn?year='.$year.'&period='.$period);
    }

    /**
     * FTA plan F13: the period's VAT return file, ?format=xlsx (protected) or xml — the filed return as
     * filed, a draft marked DRAFT. Both UIs link here.
     */
    public function file(Request $request)
    {
        // the panel's /admin/download/vat-return-file gives the same file
        return FileDownloads::vatReturnFile($request);
    }

    /** [year, period index, periods, from, to] of the request (default: the period today is in). */
    private function period(Request $request): array
    {
        return FileDownloads::vatPeriod($request);
    }
}
