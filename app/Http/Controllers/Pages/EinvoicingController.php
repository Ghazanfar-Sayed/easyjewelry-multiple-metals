<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Support\LegacyOptions;
use App\Services\EInvoice\DocumentSender;
use App\Services\EInvoice\EInvoiceExport;
use App\Services\EInvoice\PostingService;
use App\Support\EInvoiceUi;
use App\Support\Legacy;
use App\Support\PostedDocument;
use Illuminate\Http\Request;

/**
 * E-invoicing register (B2, no legacy file): every invoice, debit note, bill, expense, credit note and
 * debit note in the register, draft or posted, with its deadline (date + 13 days) — GET /einvoicing
 * (?direction = sales | purchases, ?type, ?status = needs | draft | due_soon | overdue | posted | posted_month | posted_late | all,
 * ?fromdate, ?todate, ?party, ?branch, ?search; ?export = xlsx | csv downloads every row of the filters, with the ?cols= the Columns menu shows). Opened with the VAT report permission; the Post buttons
 * need einvoice_post. The panel's VAT Filing › E-Invoicing shows the same.
 *
 * POST /einvoicepost posts one document (its view page) or several (the register's "Post selected"):
 * docs[] = "type:id", understood, confirm_word = POST, late_reason, closing_password. It is not behind
 * allowed.url (a poster may post from a document's view page without the VAT report): it checks
 * einvoice_post itself, and PostingService re-checks every document.
 */
class EinvoicingController extends PageController
{
    public const PER_PAGE = 100;

    public function index(Request $request)
    {
        $input = [
            'type' => $request->query('type'),
            'direction' => $request->query('direction'),
            'status' => $request->query('status') ?: EInvoiceUi::DEFAULT_STATUS,
            'from' => todbdate($request->query('fromdate')),
            'to' => todbdate($request->query('todate')),
            'party' => $request->query('party'),
            'branch' => $request->query('branch'),
            'search' => $request->query('search'),
        ];
        EInvoiceUi::stampRange($input['from'], $input['to']);
        $filters = EInvoiceUi::filters($input);

        $query = EInvoiceUi::query($filters)->orderBy('deadline')->orderBy('doc_number');

        if (($format = EInvoiceExport::requested($request->query('export'))) !== null) {
            return EInvoiceExport::download($format, EInvoiceExport::REGISTER_TITLE,
                EInvoiceExport::registerPeriod($input['from'], $input['to'], $input['status']),
                EInvoiceExport::register($query->get(), EInvoiceExport::requestedColumns($request->query('cols'), EInvoiceExport::REGISTER_COLUMNS)));
        }

        $rows = $query->paginate(self::PER_PAGE)->withQueryString();
        EInvoiceUi::loadItems($rows);

        return view('pages.einvoicing', [
            'input' => $input,
            'rows' => $rows,
            'tiles' => EInvoiceUi::tiles($filters),
            'parties' => EInvoiceUi::parties($filters),
            'enabled' => PostedDocument::enabled(),
            'startDate' => PostedDocument::startDate(),
            'canPost' => PostingService::canPost(),
            'allBranches' => Legacy::branch() == 0,
            'branchNames' => LegacyOptions::branches(),
        ]);
    }

    /** POST /einvoicesend: send a posted document to the ASP, or ask the ASP about one that is there (doc = "type:id"). */
    public function send(Request $request)
    {
        if (! PostingService::canPost()) {
            return swal_redirect('Not allowed', 'You are not allowed to post tax documents.');
        }
        if (! preg_match('/^([a-z]+):(\d+)$/', (string) $request->input('doc'), $m) || ! isset(PostedDocument::TYPES[$m[1]])) {
            return swal_redirect('Not sent', 'Select the document to send.');
        }
        $result = app(DocumentSender::class)->run($m[1], (int) $m[2], Legacy::userId());

        return back()->with('swal', ['title' => $result['ok'] ? 'ASP' : 'Not done', 'text' => $result['message'], 'icon' => $result['ok'] ? 'success' : 'error']);
    }

    public function post(Request $request)
    {
        if (! PostingService::canPost()) {
            return swal_redirect('Not allowed', 'You are not allowed to post tax documents.');
        }

        $docs = [];
        foreach ((array) $request->input('docs', []) as $doc) {
            if (preg_match('/^([a-z]+):(\d+)$/', (string) $doc, $m) && isset(PostedDocument::TYPES[$m[1]])) {
                $docs[$m[1].':'.(int) $m[2]] = [$m[1], (int) $m[2]];
            }
        }
        if ($docs === []) {
            return swal_redirect('Not posted', 'Select the documents to post.');
        }

        $late = count(array_filter($docs, fn ($d) => PostingService::needsReason($d[0], $d[1])));
        if (($error = EInvoiceUi::confirmError($request->input('understood'), $request->input('confirm_word'), $late, $request->input('late_reason'))) !== null) {
            return swal_redirect('Not posted', $error);
        }

        $result = app(PostingService::class)->postMany(
            array_keys($docs),
            Legacy::userId(),
            $request->input('late_reason'),
            $request->input('closing_password'),
        );

        return back()
            ->with('swal', [
                'title' => EInvoiceUi::resultTitle($result),
                'text' => EInvoiceUi::resultText($result),
                'icon' => $result['failed'] !== [] && $result['posted'] === [] ? 'error'
                    : ($result['failed'] === [] && ! in_array(false, array_column($result['asp'] ?? [], 'ok'), true) ? 'success' : 'warning'),
            ])
            ->with('einvoice_result', [
                'posted' => array_map(fn ($e) => $e->doc_number, $result['posted']),
                'failed' => $result['failed'],
            ]);
    }
}
