<?php

namespace App\Services\EInvoice;

use App\Services\ChangeLog;
use App\Services\EInvoice\Inbound\InboundMatcher;
use App\Services\Reports\ReportCell;
use App\Services\Reports\ReportFile;
use App\Support\EInvoiceReceivedUi;
use App\Support\EInvoiceUi;
use App\Support\PostedDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Excel / CSV export of the two e-invoicing lists, the same file from both UIs: the register (Classic
 * /einvoicing, panel VAT Filing › E-Invoicing) and "Received e-invoices" (Classic /einvoicereceived, its
 * panel page), every row of the page's current filters and not only the page shown. One value per column,
 * so what the screen stacks in a cell (party + TRN, posted by + when, "Not ready (2)") can be filtered in
 * a spreadsheet; dates and amounts are real dates and numbers in the .xlsx, a TRN stays text.
 */
class EInvoiceExport
{
    /** The formats offered. */
    public const FORMATS = ['xlsx', 'csv'];

    public const REGISTER_TITLE = 'E-Invoicing';

    public const RECEIVED_TITLE = 'Received e-invoices';

    // ---- the register ----------------------------------------------------------------------------

    /**
     * @param  iterable<object>  $rows  PostingService::registerQuery() rows (plain objects)
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>}
     */
    public static function register(iterable $rows): array
    {
        self::moreTime();
        $rows = collect($rows);
        EInvoiceUi::loadItems($rows);
        $branches = DB::table('tbl_branch')->pluck('name', 'id')->all();

        $out = [];
        foreach ($rows as $row) {
            $draft = EInvoiceUi::isDraft($row);
            $sending = EInvoiceUi::sending($row->doc_type, (int) $row->doc_id);
            // e-invoicing W3: the supplier sends it to us — is its e-invoice matched, or still awaited?
            $received = $sending['target'] === null ? EInvoiceReceivedUi::registerCell($row->doc_type, (int) $row->doc_id) : null;

            $out[] = [
                self::text(PostedDocument::LABELS[$row->doc_type] ?? $row->doc_type),
                self::text($row->doc_number),
                self::date($row->issue_date),
                self::date($row->deadline),
                $draft ? (int) $row->days_left : null,
                self::text($row->party_name),
                self::text($row->party_trn),
                self::text(implode('; ', EInvoiceUi::itemTexts($row->doc_type, (int) $row->doc_id))),
                self::weight(array_sum(array_column(EInvoiceUi::items($row->doc_type, (int) $row->doc_id), 'gweight'))),
                self::money($row->net),
                $row->making === null ? null : self::money($row->making),
                self::money($row->vat),
                self::text(ucfirst(EInvoiceUi::vatBaseText($row->vat_base))),
                self::money($row->total),
                self::text($branches[$row->branch] ?? ''),
                self::text(PostedDocument::STATUS_LABELS[$row->status] ?? $row->status),
                self::text($row->posted_by_name),
                self::date($row->posted_at, true),
                (int) $row->late_days > 0 ? (int) $row->late_days : null,
                self::text($row->late_reason),
                self::text($sending['label']),
                self::text(match ($received) {
                    null => '',
                    'waiting' => 'Waiting',
                    default => 'Received',
                }),
                self::text($row->fta_status ? (EInvoiceUi::FTA_LABELS[$row->fta_status] ?? $row->fta_status) : ''),
                // last: the longest text
                self::text($draft ? implode('; ', $sending['messages']) : ''),
            ];
        }

        return [
            'title' => self::REGISTER_TITLE,
            'headers' => ['Type', 'Number', 'Issue date', 'Deadline', 'Days left', 'Party', 'TRN', 'Description', 'Gross weight (g)', 'Net', 'Making', 'VAT', 'VAT charged', 'Total', 'Branch', 'Status',
                'Posted by', 'Posted at', 'Days late', 'Late reason', 'Sent as', 'Supplier e-invoice', 'FTA', 'To fix before sending'],
            'rows' => $out,
        ];
    }

    /** The line under the title: the dates and the Status filter, since the page opens on "Needs posting". */
    public static function registerPeriod(?string $from, ?string $to, ?string $status): string
    {
        $status = isset(EInvoiceUi::STATUS_FILTERS[(string) $status]) ? (string) $status : EInvoiceUi::DEFAULT_STATUS;

        return ReportFile::periodLabel($from, $to).' · Status: '.EInvoiceUi::STATUS_FILTERS[$status];
    }

    // ---- received e-invoices -----------------------------------------------------------------------

    /**
     * A tab of "Received e-invoices": For review / Matched / Ignored, or the purchases waiting for theirs.
     *
     * @param  iterable<object>  $rows  InboundMatcher::listQuery() rows, withoutReceivedQuery() rows for the waiting tab
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>}
     */
    public static function received(string $tab, iterable $rows): array
    {
        self::moreTime();

        return $tab === EInvoiceReceivedUi::WAITING_TAB ? self::waiting($rows) : self::receivedList($tab, $rows);
    }

    public static function receivedPeriod(string $tab, ?string $from, ?string $to): string
    {
        return ReportFile::periodLabel($from, $to).' · '.(EInvoiceReceivedUi::TABS[$tab] ?? $tab);
    }

    private static function receivedList(string $tab, iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $cells = [
                self::date($row->received_at, true),
                self::text($row->source === 'upload' ? 'Uploaded' : 'Provider'),
                self::text(EInvoiceReceivedUi::kindLabel($row->doc_kind)),
                self::text($row->party_name ?: $row->seller_name),
                self::text($row->seller_trn),
                self::text($row->party_id === null ? 'No' : 'Yes'),
                self::text($row->number),
                self::date($row->issue_date),
                self::date($row->due_date),
                self::text($row->currency),
                self::money($row->net),
                self::money($row->vat),
                self::money($row->total),
            ];

            if ($tab === InboundMatcher::STATUS_MATCHED) {
                $ours = EInvoiceReceivedUi::matchedDoc($row);
                array_push($cells, self::text($ours['number'] ?? ''), self::text($ours['type_label'] ?? ''), self::date($row->matched_at));
            } elseif ($tab === InboundMatcher::STATUS_IGNORED) {
                $cells[] = self::text($row->ignore_reason);
            } else {
                $best = EInvoiceReceivedUi::bestMatch($row);
                array_push($cells, self::text($best['number'] ?? 'No match'), $best === null ? null : (int) $best['score']);
            }
            $out[] = $cells;
        }

        return [
            'title' => EInvoiceReceivedUi::TABS[$tab] ?? self::RECEIVED_TITLE,
            'headers' => array_merge(
                ['Received', 'Source', 'Kind', 'From', 'TRN', 'In your parties', 'Their number', 'Issue date', 'Due date', 'Currency', 'Net', 'VAT', 'Total'],
                match ($tab) {
                    InboundMatcher::STATUS_MATCHED => ['Matched to', 'Document type', 'Matched on'],
                    InboundMatcher::STATUS_IGNORED => ['Reason'],
                    default => ['Best match', 'Match %'],
                },
            ),
            'rows' => $out,
        ];
    }

    private static function waiting(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                self::text(PostedDocument::LABELS[$row->doc_type] ?? $row->doc_type),
                self::text($row->doc_number),
                self::date($row->issue_date),
                self::text($row->party_name),
                self::text($row->party_trn),
                self::money($row->net),
                self::money($row->vat),
                self::money($row->total),
                (int) floor((time() - strtotime((string) $row->issue_date)) / 86400),
            ];
        }

        return [
            'title' => 'Without a received e-invoice',
            'headers' => ['Type', 'Number', 'Date', 'Supplier', 'TRN', 'Net', 'VAT', 'Total', 'Days waiting'],
            'rows' => $out,
        ];
    }

    // ---- the file (Classic; the panel pages use ExportsReport) -----------------------------------------

    /** The format a Classic page is asked for (?export=xlsx|csv), or null: show the page. */
    public static function requested(mixed $format): ?string
    {
        return is_string($format) && in_array($format, self::FORMATS, true) ? $format : null;
    }

    /** The sheet as a download, logged in the System Audit Log like every exported report. */
    public static function download(string $format, string $title, string $period, array $sheet): StreamedResponse
    {
        [$name, $type, $content] = app(ReportFile::class)->document($format, $title, $period, [$sheet], Str::slug($title, '_').'_'.date('Ymd_His'));
        ChangeLog::exported('Report', $title.' ('.$period.') as '.strtoupper($format), hash('sha256', $content));

        return response()->streamDownload(fn () => print ($content), $name, ['Content-Type' => $type]);
    }

    // ---- cells ---------------------------------------------------------------------------------------

    /** Always text: a 15-digit TRN or a supplier's number would otherwise turn into a figure (1.00E+14). */
    private static function text(mixed $value): ReportCell
    {
        return new ReportCell(trim((string) $value));
    }

    private static function money(mixed $value): ReportCell
    {
        return self::number((float) $value, (int) cfg('amount_accuracy'));
    }

    /** Grams; empty when the document has none (an expense, a service). */
    private static function weight(float $grams): ?ReportCell
    {
        $decimals = (int) cfg('weight_accuracy');

        return round($grams, $decimals) == 0 ? null : self::number($grams, $decimals);
    }

    private static function number(float $value, int $decimals): ReportCell
    {
        $number = round($value, $decimals);

        return new ReportCell(number_format($number, $decimals, '.', ''), $number, '#,##0'.($decimals > 0 ? '.'.str_repeat('0', $decimals) : ''));
    }

    /** 21/12/2026 (10:33), a real date in Excel so it sorts and filters by month. */
    private static function date(mixed $value, bool $time = false): ReportCell
    {
        $stamp = $value ? strtotime((string) $value) : false;
        if ($stamp === false) {
            return new ReportCell('');
        }
        $serial = ExcelDate::stringToExcel(date($time ? 'Y-m-d H:i:s' : 'Y-m-d', $stamp));

        return new ReportCell(date($time ? 'd/m/Y H:i' : 'd/m/Y', $stamp), $serial === false ? null : (float) $serial, $time ? 'dd/mm/yyyy hh:mm' : 'dd/mm/yyyy');
    }

    /** "Sent as" and "Best match" are worked out per document: a long list needs more than a page's time. */
    private static function moreTime(): void
    {
        if ((int) ini_get('max_execution_time') !== 0) {
            @set_time_limit(300);
        }
    }
}
