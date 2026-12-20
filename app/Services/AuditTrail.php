<?php

namespace App\Services;

use App\Filament\Resources;
use App\Http\Controllers\Pages;
use App\Support\Legacy;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The company-wide audit log (QuickBooks "Audit Log"): every event of every
 * per-document audit log (tbl_*_audit) in one list — who added, edited, deleted or
 * printed what, and when.
 *
 * Each source is one of the per-module logs; its table / column names, labels and
 * formatting come from that log's service, its links from the classic list
 * controller (auditConfig()) and the Filament audit resource. A new audit log only
 * needs one line in SOURCES to appear here.
 */
class AuditTrail
{
    /** key => [classic list controller, Filament audit resource] */
    public const SOURCES = [
        'invoice' => [Pages\InvoiceauditController::class, Resources\InvoiceAudits\InvoiceAuditResource::class],
        'salesreturn' => [Pages\SalesreturnauditController::class, Resources\SalesReturnAudits\SalesReturnAuditResource::class],
        'bill' => [Pages\BillauditController::class, Resources\BillAudits\BillAuditResource::class],
        'purchasereturn' => [Pages\PurchasereturnauditController::class, Resources\PurchaseReturnAudits\PurchaseReturnAuditResource::class],
        'exchange' => [Pages\ExchangemetalauditController::class, Resources\ExchangeMetalAudits\ExchangeMetalAuditResource::class],
        'metalrevaluation' => [Pages\MetalrevaluationauditController::class, Resources\MetalRevaluationAudits\MetalRevaluationAuditResource::class],
        'fixing' => [Pages\FixmetalauditController::class, Resources\FixMetalAudits\FixMetalAuditResource::class],
        'transactionmetal' => [Pages\TransactionmetalauditController::class, Resources\TransactionMetalAudits\TransactionMetalAuditResource::class],
        'transactioncurrency' => [Pages\TransactioncurrencyauditController::class, Resources\TransactionCurrencyAudits\TransactionCurrencyAuditResource::class],
        'banktransfer' => [Pages\BanktransferauditController::class, Resources\BankTransferAudits\BankTransferAuditResource::class],
        'transfermetal' => [Pages\TransfermetalauditController::class, Resources\TransferMetalAudits\TransferMetalAuditResource::class],
        'locationchange' => [Pages\LocationchangeauditController::class, Resources\LocationChangeAudits\LocationChangeAuditResource::class],
        'cheque' => [Pages\ChequeauditController::class, Resources\ChequeAudits\ChequeAuditResource::class],
        'income' => [Pages\IncomeauditController::class, Resources\IncomeAudits\IncomeAuditResource::class],
        'journal' => [Pages\JournalauditController::class, Resources\JournalAudits\JournalAuditResource::class],
        'metalopening' => [Pages\MetalopeningauditController::class, Resources\OpeningAudits\OpeningAuditResource::class],
        'partyopening' => [Pages\PartyopeningauditController::class, Resources\PartyOpeningAudits\PartyOpeningAuditResource::class],
        'accountopening' => [Pages\AccountopeningauditController::class, Resources\AccountOpeningAudits\AccountOpeningAuditResource::class],
        'item' => [Pages\ItemauditController::class, Resources\ItemAudits\ItemAuditResource::class],
    ];

    /**
     * 'Posted' is the metal revaluation applying its lines to stock (and a tax document posted for e-invoicing);
     * 'E-invoice matched' / 'E-invoice unmatched' a bill, expense or purchase return linked to / unlinked from the
     * supplier's received e-invoice (App\Services\EInvoice\Inbound\InboundMatcher).
     */
    public const ACTIONS = ['Added', 'Edited', 'Deleted', 'Printed', 'Posted', 'E-invoice matched', 'E-invoice unmatched'];

    /** QuickBooks' "Date changed" choices; "custom" uses the From / To dates. */
    public const PERIODS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'this_week' => 'This week',
        'last_week' => 'Last week',
        'last_7_days' => 'Last 7 days',
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'last_30_days' => 'Last 30 days',
        'this_year' => 'This year',
        'custom' => 'Custom dates',
    ];

    /** @var array<string, array<string, mixed>>|null */
    protected static ?array $sources = null;

    /**
     * Every source with its labels and links.
     *
     * @return array<string, array{key: string, label: string, noun: string, service: class-string<InvoiceAuditService>, detailUrl: string, listUrl: string, param: string, filament: class-string}>
     */
    public static function sources(): array
    {
        if (static::$sources !== null) {
            return static::$sources;
        }

        $out = [];
        foreach (static::SOURCES as $key => [$controller, $resource]) {
            $config = $controller::auditConfig();
            $out[$key] = [
                'key' => $key,
                'label' => preg_replace('/ Audit Log$/', '', $config['title']),
                'noun' => $config['noun'],
                'service' => $config['service'],
                'detailUrl' => $config['detailUrl'],
                'listUrl' => $config['listUrl'],
                'param' => $config['param'],
                'filament' => $resource,
            ];
        }

        return static::$sources = $out;
    }

    /** @return array<string, string> key => label, for the "Event type" filter */
    public static function sourceOptions(): array
    {
        return array_map(fn (array $s) => $s['label'], static::sources());
    }

    /**
     * The period's first and last day (Y-m-d). Unknown periods fall back to today;
     * "custom" uses $from / $to (either may be blank: open-ended, capped at today / the earliest event).
     *
     * @return array{0: string, 1: string}
     */
    public static function range(?string $period, ?string $from = null, ?string $to = null): array
    {
        $today = Carbon::today();

        return match ($period) {
            'yesterday' => [$today->copy()->subDay()->toDateString(), $today->copy()->subDay()->toDateString()],
            'this_week' => [$today->copy()->startOfWeek()->toDateString(), $today->toDateString()],
            'last_week' => [$today->copy()->subWeek()->startOfWeek()->toDateString(), $today->copy()->subWeek()->endOfWeek()->toDateString()],
            'last_7_days' => [$today->copy()->subDays(6)->toDateString(), $today->toDateString()],
            'this_month' => [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'last_30_days' => [$today->copy()->subDays(29)->toDateString(), $today->toDateString()],
            'this_year' => [$today->copy()->startOfYear()->toDateString(), $today->toDateString()],
            'custom' => [static::validDate($from) ?? '2000-01-01', static::validDate($to) ?? $today->toDateString()],
            default => [$today->toDateString(), $today->toDateString()],
        };
    }

    protected static function validDate(?string $date): ?string
    {
        return ($date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) ? $date : null;
    }

    /**
     * All matching events of the chosen sources as one query (a UNION ALL of the audit
     * tables with common column names), newest first.
     *
     * Columns: source, id, doc_id, action, user_id, branch, event_at, doc_date, ref,
     * party_name, total, currency_abb, summary.
     *
     * @param  array{sources?: array<string>|string|null, action?: ?string, user?: int|string|null, search?: ?string}  $filters
     */
    public static function query(string $from, string $to, array $filters = []): Builder
    {
        // unknown keys are ignored; nothing (valid) chosen = every source
        $wanted = array_values(array_intersect(array_filter((array) ($filters['sources'] ?? [])), array_keys(static::sources())));
        $action = in_array($filters['action'] ?? null, static::ACTIONS, true) ? $filters['action'] : null;
        $user = (int) ($filters['user'] ?? 0);
        $branch = Legacy::branch();
        $text = static::textColumn(...);

        $union = null;
        foreach (static::sources() as $key => $source) {
            if ($wanted && ! in_array($key, $wanted, true)) {
                continue;
            }
            $service = $source['service'];

            // table / column names are constants of the audit services, never user input
            $part = DB::table($service::AUDIT_TABLE)
                ->selectRaw("'".$key."' as source, id, `".$service::DOC_ID_COLUMN.'` as doc_id, '.$text('action', 'action').', user_id, branch, event_at, `'
                    .$service::DOC_DATE_COLUMN.'` as doc_date, '.$text($service::DOC_REF_COLUMN, 'ref').', '.$text('party_name', 'party_name')
                    .', total, '.$text('currency_abb', 'currency_abb').', '.$text('summary', 'summary'))
                ->whereBetween('event_at', [$from.' 00:00:00', $to.' 23:59:59'])
                ->when($action, fn ($q) => $q->where('action', $action))
                ->when($user > 0, fn ($q) => $q->where('user_id', $user))
                ->when($branch !== 0 && $service::BRANCH_SCOPED, fn ($q) => $q->where('branch', $branch));

            $union = $union === null ? $part : $union->unionAll($part);
        }

        $search = trim((string) ($filters['search'] ?? ''));

        return DB::query()
            ->fromSub($union, 'a')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('party_name', 'like', '%'.$search.'%')
                ->orWhere('ref', 'like', '%'.$search.'%')
                ->orWhere('summary', 'like', '%'.$search.'%')
                ->when(ctype_digit($search), fn ($d) => $d->orWhere('doc_id', (int) $search))))
            ->orderByDesc('event_at')
            ->orderByDesc('id');
    }

    /**
     * A text column of one audit table in the connection's charset / collation.
     *
     * The audit tables do not all share one collation: tbl_invoice_audit was created by the legacy app
     * with the server's default (utf8mb4_unicode_ci on some servers) and the later ones with
     * utf8mb4_0900_ai_ci. MySQL refuses a UNION whose text columns differ ("Illegal mix of collations
     * for operation 'UNION'"), so every text column is brought to one collation here. The WHERE
     * clauses still compare the raw columns, so their indexes are used as before.
     */
    protected static function textColumn(string $column, string $alias): string
    {
        $config = DB::connection()->getConfig();
        $charset = preg_match('/^[a-z0-9_]+$/', (string) ($config['charset'] ?? '')) ? $config['charset'] : 'utf8mb4';
        $collation = preg_match('/^[a-z0-9_]+$/', (string) ($config['collation'] ?? '')) ? $config['collation'] : 'utf8mb4_unicode_ci';

        return 'CONVERT(`'.$column.'` USING '.$charset.') COLLATE '.$collation.' as `'.$alias.'`';
    }

    /**
     * Event counts per source and action (the summary grid), in SOURCES order.
     *
     * @return array<string, array<string, int>> source => action => count
     */
    public static function counts(Builder $query): array
    {
        $counts = [];
        foreach ((clone $query)->reorder()->select('source', 'action', DB::raw('count(*) as c'))->groupBy('source', 'action')->get() as $row) {
            $counts[$row->source][$row->action] = (int) $row->c;
        }

        return array_intersect_key(array_replace(array_fill_keys(array_keys(static::sources()), []), $counts), $counts);
    }

    /**
     * Display values of one event row (an item of query()).
     *
     * @return array{source: array, event: string, action: string, user: string, name: string, date: string, amount: string, summary: string, branch: string, classicUrl: string, filamentUrl: string}
     */
    public static function present(object $row): array
    {
        $source = static::sources()[$row->source];
        $service = $source['service'];

        $amount = '';
        if ($row->total !== null) {
            $value = $service::displayValue($row->total, $service::TOTAL_TYPE);
            $amount = match ($service::TOTAL_TYPE) {
                'amount' => trim($value.' '.$row->currency_abb),
                'weight' => $service::TOTAL_LABEL.' '.$value.' g',
                default => $service::TOTAL_LABEL.' '.$value,
            };
        }

        $docId = (int) $row->doc_id;

        return [
            'source' => $source,
            'event' => $source['noun'].' #'.$docId.' '.strtolower((string) $row->action),
            'action' => (string) $row->action,
            'user' => $service::userName($row->user_id),
            'name' => (string) $row->party_name,
            'ref' => (string) $row->ref,
            'date' => $row->doc_date ? date('d/M/Y', strtotime((string) $row->doc_date)) : '',
            'amount' => $amount,
            'summary' => (string) $row->summary,
            'branch' => (int) $row->branch > 0 ? (string) (fetchbranchname($row->branch) ?? '') : '',
            'classicUrl' => url($source['detailUrl']).'?id='.(int) $row->id,
            'docHistoryUrl' => url($source['listUrl']).'?'.$source['param'].'='.$docId,
            'filamentUrl' => $source['filament']::getUrl('view', ['record' => (int) $row->id]),
        ];
    }

    /** The events as CSV text (FTA plan F17: the audit log for auditors). */
    public static function csv(iterable $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Time', 'User', 'Event', 'Document date', 'Name', 'Reference', 'Amount', 'Branch', 'Changes']);
        foreach ($rows as $row) {
            $p = static::present($row);
            fputcsv($out, [$row->event_at, $p['user'], $p['event'], $p['date'], $p['name'], $p['ref'], $p['amount'], $p['branch'], $p['summary']]);
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /** Bootstrap / Filament colour of an action badge. */
    public static function actionColor(string $action): string
    {
        return match ($action) {
            'Added' => 'success',
            'Edited' => 'warning',
            'Deleted', 'Voided' => 'danger',
            'Printed' => 'info',
            'Posted' => 'primary', // e-invoicing register: posted, final
            'E-invoice matched' => 'info', // e-invoicing W3: linked to the supplier's received e-invoice
            default => 'secondary',
        };
    }
}
