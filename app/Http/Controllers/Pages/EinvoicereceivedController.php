<?php

namespace App\Http\Controllers\Pages;

use App\Services\EInvoice\EInvoiceExport;
use App\Services\EInvoice\Inbound\InboundMatcher;
use App\Services\EInvoice\Inbound\InboundSync;
use App\Support\EInvoiceReceivedUi;
use App\Support\FileDownloads;
use App\Support\Legacy;
use App\Support\PostedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * E-invoicing W3, "Received e-invoices" (no legacy file; the panel's VAT Filing › Received e-invoices shows the
 * same): the e-invoices suppliers sent us through the e-invoicing provider or that were uploaded as XML, in the
 * QuickBooks bank-feed way — For review / Matched / Ignored — with Match / Create / Ignore, plus the purchases still
 * waiting for theirs. GET /einvoicereceived (?tab = new | matched | ignored | waiting, ?kind, ?party, ?fromdate,
 * ?todate, ?search, ?unknown, ?old; ?export = xlsx | csv downloads every row of the tab and filters, with the ?cols= its Columns menu shows; ?show=ID opens a row's detail, &confirm=type:id its differences to accept).
 * Opened with the VAT report permission (allowed.url alias); every POST needs einvoice_inbound
 * (InboundMatcher::canManage) and InboundMatcher re-checks it.
 */
class EinvoicereceivedController extends PageController
{
    public const PER_PAGE = 50;

    public function index(Request $request)
    {
        InboundSync::recogniseUnknown(); // a party added since (Create supplier) is recognised by its TRN

        $tab = (string) $request->query('tab', InboundMatcher::STATUS_NEW);
        $tab = isset(EInvoiceReceivedUi::TABS[$tab]) ? $tab : InboundMatcher::STATUS_NEW;
        $input = [
            'tab' => $tab,
            'kind' => $request->query('kind'),
            'party' => $request->query('party'),
            'from' => todbdate($request->query('fromdate')),
            'to' => todbdate($request->query('todate')),
            'search' => $request->query('search'),
            'unknown' => $request->boolean('unknown'),
            'old' => $request->boolean('old'),
        ];

        if ($tab === EInvoiceReceivedUi::WAITING_TAB) {
            $query = InboundMatcher::withoutReceivedQuery(array_filter(['from' => $input['from'], 'to' => $input['to'], 'party' => $input['party'], 'search' => $input['search']]))
                ->orderBy('reg.issue_date')->orderBy('reg.doc_number');
        } else {
            $query = InboundMatcher::listQuery(EInvoiceReceivedUi::filters($input))
                ->orderByDesc('i.received_at')->orderByDesc('i.id');
        }

        if (($format = EInvoiceExport::requested($request->query('export'))) !== null) {
            return EInvoiceExport::download($format, EInvoiceExport::RECEIVED_TITLE,
                EInvoiceExport::receivedPeriod($tab, $input['from'], $input['to']), EInvoiceExport::received($tab, $query->get(), EInvoiceExport::requestedColumns($request->query('cols'), EInvoiceExport::receivedColumns($tab))));
        }

        $rows = $query->paginate(self::PER_PAGE)->withQueryString();

        $canManage = InboundMatcher::canManage();
        $detail = null;
        if (($show = (int) $request->query('show')) > 0 && ($row = InboundMatcher::row($show)) !== null) {
            $detail = [
                'row' => $row,
                'candidates' => $row->status === InboundMatcher::STATUS_NEW ? InboundMatcher::candidates($show) : [],
                'matched' => EInvoiceReceivedUi::matchedDoc($row),
                'events' => EInvoiceReceivedUi::events($show),
                'prefill' => InboundMatcher::prefill($show),
                'create' => $canManage && $row->status === InboundMatcher::STATUS_NEW ? EInvoiceReceivedUi::createOptions($show) : [],
                'confirm' => $this->confirmation($row, (string) $request->query('confirm')),
            ];
        }

        return view('pages.einvoicereceived', [
            'input' => $input,
            'rows' => $rows,
            'tiles' => InboundMatcher::tiles(),
            'connection' => EInvoiceReceivedUi::connection(),
            'canManage' => $canManage,
            'detail' => $detail,
            'filterParties' => DB::table('tbl_einvoice_inbound as i')->join('tbl_party as p', 'p.id', '=', 'i.party_id')
                ->distinct()->orderBy('p.party_name')->pluck('p.party_name', 'p.id')->all(),
            'allParties' => $canManage && $detail !== null && $detail['row']->status === InboundMatcher::STATUS_NEW ? EInvoiceReceivedUi::parties() : [],
            'maxMb' => round((int) config('einvoice.inbound.max_xml_bytes', 5 * 1024 * 1024) / 1048576, 1),
        ]);
    }

    /** The differences of ?confirm=type:id (a match that needs them accepted), or null. */
    private function confirmation(object $row, string $confirm): ?array
    {
        if ($row->status !== InboundMatcher::STATUS_NEW || ! preg_match('/^([a-z]+):(\d+)$/', $confirm, $m) || ! isset(PostedDocument::TYPES[$m[1]])) {
            return null;
        }
        $ours = InboundMatcher::ours($m[1], (int) $m[2]);

        return $ours === null ? null : ['ours' => $ours, 'differences' => InboundMatcher::differences($row, $ours)];
    }

    // ---- actions --------------------------------------------------------------------------------

    public function fetch()
    {
        if (($refused = $this->refuse()) !== null) {
            return $refused;
        }
        $r = EInvoiceReceivedUi::fetch();

        return swal_redirect($r['title'], $r['text'], $r['icon']);
    }

    public function upload(Request $request)
    {
        if (($refused = $this->refuse()) !== null) {
            return $refused;
        }
        $file = $request->file('xmlfile');
        if ($file === null) {
            return swal_redirect('Not uploaded', 'Choose the e-invoice XML file.');
        }
        if (strtolower((string) $file->getClientOriginalExtension()) !== 'xml') {
            return swal_redirect('Not uploaded', 'Choose an .xml file (the PINT-AE e-invoice the supplier sent).');
        }
        $r = EInvoiceReceivedUi::upload($file, Legacy::userId());
        if ($r['id'] !== null) {
            return swal_redirect($r['title'], $r['text'], $r['icon'], EInvoiceReceivedUi::rowUrl($r['id']));
        }

        return swal_redirect($r['title'], $r['text'], $r['icon']);
    }

    public function test()
    {
        $r = EInvoiceReceivedUi::testConnection();

        return swal_redirect($r['title'], $r['text'], $r['icon']);
    }

    public function match(Request $request)
    {
        if (($refused = $this->refuse()) !== null) {
            return $refused;
        }
        $id = (int) $request->input('id');
        if (! preg_match('/^([a-z]+):(\d+)$/', (string) $request->input('doc'), $m)) {
            return swal_redirect('Not matched', 'Choose the document to match.', 'error', EInvoiceReceivedUi::rowUrl($id));
        }
        $confirm = $request->boolean('confirm');
        if ($request->has('confirm') && ! $request->boolean('accept')) {
            return swal_redirect('Not matched', 'Tick "I accept these differences" to match them.', 'warning',
                EInvoiceReceivedUi::pageUrl(false, ['tab' => 'new', 'show' => $id, 'confirm' => $m[1].':'.$m[2]]));
        }
        $r = InboundMatcher::match($id, $m[1], (int) $m[2], Legacy::userId(), $confirm);
        if ($r['needs_confirmation']) {
            return swal_redirect('Check the differences', $r['message'], 'warning',
                EInvoiceReceivedUi::pageUrl(false, ['tab' => 'new', 'show' => $id, 'confirm' => $m[1].':'.$m[2]]));
        }

        return swal_redirect($r['ok'] ? 'Matched' : 'Not matched', $r['message'], $r['ok'] ? 'success' : 'error',
            $r['ok'] ? EInvoiceReceivedUi::pageUrl(false, ['tab' => 'new']) : EInvoiceReceivedUi::rowUrl($id));
    }

    public function ignore(Request $request)
    {
        if (($refused = $this->refuse()) !== null) {
            return $refused;
        }
        $reason = trim((string) $request->input('reason'));
        $note = trim((string) $request->input('note'));
        $text = trim($reason.($reason !== '' && $note !== '' ? ' — ' : '').$note);
        $r = InboundMatcher::ignore((int) $request->input('id'), $text, Legacy::userId());

        return swal_redirect($r['ok'] ? 'Ignored' : 'Not ignored', $r['message'], $r['ok'] ? 'success' : 'error');
    }

    public function restore(Request $request)
    {
        if (($refused = $this->refuse()) !== null) {
            return $refused;
        }
        $r = InboundMatcher::restore((int) $request->input('id'), Legacy::userId());

        return swal_redirect($r['ok'] ? 'Restored' : 'Not restored', $r['message'], $r['ok'] ? 'success' : 'error');
    }

    public function unmatch(Request $request)
    {
        if (($refused = $this->refuse()) !== null) {
            return $refused;
        }
        $r = InboundMatcher::unmatch((int) $request->input('id'), Legacy::userId());

        return swal_redirect($r['ok'] ? 'Unmatched' : 'Not unmatched', $r['message'], $r['ok'] ? 'success' : 'error');
    }

    public function party(Request $request)
    {
        if (($refused = $this->refuse()) !== null) {
            return $refused;
        }
        $id = (int) $request->input('id');
        $r = InboundMatcher::setParty($id, (int) $request->input('party'), Legacy::userId());

        return swal_redirect($r['ok'] ? 'Saved' : 'Not saved', $r['message'], $r['ok'] ? 'success' : 'error', EInvoiceReceivedUi::rowUrl($id));
    }

    /** GET /einvoicereceivedxml?id= — the stored XML of a received e-invoice. */
    public function xml(Request $request)
    {
        // the panel's /admin/download/received-e-invoice/{id} gives the same file
        return FileDownloads::receivedEInvoiceXml((int) $request->query('id'))
            ?? swal_redirect('No XML', 'The XML of this received e-invoice is not stored.');
    }

    private function refuse()
    {
        return InboundMatcher::canManage() ? null : swal_redirect('Not allowed', 'You are not allowed to manage received e-invoices.');
    }
}
