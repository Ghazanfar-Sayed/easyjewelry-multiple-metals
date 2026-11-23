<?php

namespace App\Http\Controllers\Pages;

use App\Services\ChangeLog;
use App\Services\VatReturnFile\VatReturnFile;
use App\Services\VatReturnService;
use App\Support\Legacy;
use App\Support\VatPeriods;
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
        [, , , $from, $to] = $this->period($request);
        $format = (string) $request->query('format', 'xlsx');
        if (! array_key_exists($format, VatReturnFile::FORMATS)) {
            abort(404);
        }

        [$name, $type, $content] = app(VatReturnFile::class)->render($format, $from, $to);
        ChangeLog::exported('VAT return file', $name, hash('sha256', $content)); // FTA plan F17

        return response($content, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** [year, period index, periods, from, to] of the request (default: the period today is in). */
    private function period(Request $request): array
    {
        $year = (int) ($request->input('year') ?: date('Y'));
        $periods = VatPeriods::periods(null, $year);
        $period = $request->has('period') ? (int) $request->input('period') : null;
        if ($period === null) {
            $period = 0;
            foreach ($periods as $i => [, $from, $to]) {
                if (date('Y-m-d') >= $from && date('Y-m-d') <= $to) {
                    $period = $i;
                }
            }
        }
        $period = array_key_exists($period, $periods) ? $period : 0;
        [, $from, $to] = $periods[$period];

        return [$year, $period, $periods, $from, $to];
    }
}
