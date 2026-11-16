<?php

namespace App\Http\Controllers\Pages;

use App\Services\CorporateTaxService;
use App\Support\Legacy;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * UAE Corporate Tax (no legacy file): the computation of a tax year (App\Services\CorporateTaxService,
 * the panel's Corporate Tax page shows the same), the add-back / deduction lines, losses brought forward
 * and the Small Business Relief election saved as a draft, "Post provision" (administrators) and a print
 * view. Opened by the vatreport permission (EnsureAllowedUrl alias).
 */
class CorporatetaxController extends PageController
{
    public function index(Request $request)
    {
        $service = app(CorporateTaxService::class);
        $year = $this->year($request, $service);
        $saved = $service->find($year);
        $ct = $service->compute($year);

        return view('pages.corporatetax', compact('year', 'saved', 'ct'));
    }

    /** Save the adjustments as a draft. */
    public function store(Request $request)
    {
        $service = app(CorporateTaxService::class);
        $year = $this->year($request, $service);
        $service->saveDraft($year, $this->adjustments($request), Legacy::userId());

        return swal_redirect('Saved', 'The Corporate Tax adjustments for FY '.$year.' were saved.', 'success', '/corporatetax?year='.$year);
    }

    /** Post (or re-post) the provision journal with the adjustments on the form. Administrators only. */
    public function post(Request $request)
    {
        abort_unless(Legacy::role() === 1, 403, 'Only an administrator can post the Corporate Tax provision.');

        $service = app(CorporateTaxService::class);
        $year = $this->year($request, $service);

        try {
            $result = $service->post($year, Legacy::userId(), $this->adjustments($request));
        } catch (RuntimeException $e) {
            return swal_redirect('Please try again !', $e->getMessage(), 'error', '/corporatetax?year='.$year);
        }

        $text = match ($result['action']) {
            'created' => 'Journal #'.$result['journal_id'].' posted.',
            'updated' => 'Journal #'.$result['journal_id'].' updated.',
            'deleted' => 'No Corporate Tax is due: the provision journal was deleted.',
            default => 'No Corporate Tax is due: no journal was posted.',
        };

        return swal_redirect('Provision posted', $text, 'success', '/corporatetax?year='.$year);
    }

    public function print(Request $request)
    {
        $service = app(CorporateTaxService::class);
        $year = $this->year($request, $service);
        $saved = $service->find($year);
        $ct = $service->compute($year);

        return view('pages.corporatetaxprint', compact('year', 'saved', 'ct'));
    }

    private function year(Request $request, CorporateTaxService $service): int
    {
        $year = (int) $request->input('year');

        return $year >= 2023 && $year <= 2100 ? $year : $service->currentYear();
    }

    private function adjustments(Request $request): array
    {
        return [
            'addbacks' => array_values((array) $request->input('addbacks', [])),
            'deductions' => array_values((array) $request->input('deductions', [])),
            'losses_bf' => $request->input('losses_bf', 0),
            'sbr_elected' => $request->boolean('sbr_elected'),
        ];
    }
}
