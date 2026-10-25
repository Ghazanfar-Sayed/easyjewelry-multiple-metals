<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\Reports\LedgerFilters;
use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use App\Support\ReportPeriod;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Base of the Classic "Gold Ledger" report pages (Reports > Gold Ledger) — PORT-ERA FEATURE, NO
 * LEGACY FILE (README "Gold ledger"): /goldtradingpnl, /goldmakingpnl, /goldinventoryvaluation,
 * /goldbusinesssummary, /goldobligations and /ledgerreconciliation. Their Filament twins are
 * App\Filament\Pages\Reports\GoldLedger\*.
 *
 * Every figure comes from App\Services\GoldLedger\Reports\*, which read the posted ledger; a page
 * only reads its filters and formats the result:
 *
 *  - filters: the GET query of the shared filter bar (pages/partials/gold-ledger-filters), hard cast
 *    and whitelisted here, then handed to LedgerFilters::from(). The period is the ReportPeriod
 *    preset list of the Profit & Loss Statement (From / To only drive the range on "Custom Date");
 *    the branch select only shows for a user of every branch (legacy rule), a branch user is
 *    always held to their own branch;
 *  - every quantity / amount is a Brick\Math\BigDecimal and becomes a float only to be printed
 *    (Dec::float() + number_format() with the weight / amount accuracy) — never summed here.
 *
 * Who may open them: the audience of the other P&L pages (EnsureAllowedUrl::ALIASES maps each
 * page to profitandlosssheet.php); Ledger Reconciliation is admin only on top of that.
 */
abstract class GoldLedgerReportController extends PageController
{
    /** The Classic page each posted document opens on (?id=). */
    public const DOCUMENT_PAGES = [
        SourceType::INVOICE => '/viewinvoice?id=',
        SourceType::BILL => '/viewbill?id=',
        SourceType::SALES_RETURN => '/viewsalesreturn?id=',
        SourceType::PURCHASE_RETURN => '/viewpurchasereturn?id=',
        SourceType::OPENING => '/viewopening?id=',
        SourceType::FIXING => '/viewfixing?id=',
        SourceType::VOUCHER => '/viewtransactionm?id=',
        SourceType::EXCHANGE => '/viewexchangemetal?id=',
        SourceType::PARTY_OPENING => '/partystatement?id=',
    ];

    /** The labels of tbl_ledger_event.flags (same wording as the Filament twin). */
    public const FLAG_LABELS = [
        'deemed' => 'Cost estimated',
        'uncovered' => 'Uncovered',
        'unlinked' => 'Return not linked',
    ];

    public const FLAG_HINTS = [
        'deemed' => 'No making layer was left: the cost is the item\'s last making cost (deemed)',
        'uncovered' => 'Sold while no priced gold covered these grams (history before go-live): excluded from the realised result',
        'unlinked' => 'The return could not be traced to its sale: re-entered at the refunded price',
    ];

    /** The Classic page of a document, or null when it has none. */
    public static function documentUrl(string $type, int $id): ?string
    {
        return ($id > 0 && isset(self::DOCUMENT_PAGES[$type])) ? url(self::DOCUMENT_PAGES[$type].$id) : null;
    }

    public static function weight(mixed $value): string
    {
        return $value === null ? '—' : number_format(Dec::float($value), (int) cfg('weight_accuracy'));
    }

    public static function amount(mixed $value): string
    {
        return $value === null ? '—' : number_format(Dec::float($value), (int) cfg('amount_accuracy'));
    }

    public static function purity(mixed $value): string
    {
        return $value === null ? '—' : number_format(Dec::float($value), 4);
    }

    /** text-danger for a loss, text-success for a gain. */
    public static function tone(mixed $value): string
    {
        if (! $value instanceof BigDecimal) {
            return '';
        }

        return $value->isNegative() ? 'text-danger' : ($value->isPositive() ? 'text-success' : '');
    }

    /** One query string value as a string (an array / missing value is null). */
    protected function str(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) ? trim($value) : null;
    }

    /** The branch the report is held to: a branch user's own, else ?branch= (0 = all). */
    protected function branchFilter(Request $request): int
    {
        if (Legacy::branch() !== 0) {
            return Legacy::branch();
        }

        $branch = $this->str($request, 'branch');

        return ($branch === null || ! ctype_digit($branch)) ? 0 : (int) $branch;
    }

    /**
     * The request's filters: [LedgerFilters, $f] where $f is what the filter bar shows.
     *
     * @param  list<int>  $kinds  the transaction types the page offers (none: no type filter)
     * @param  bool  $period  false for the pages without a period (valuation, obligations): ?todate only
     * @return array{0: LedgerFilters, 1: array<string, mixed>}
     */
    protected function ledgerFilters(Request $request, array $kinds = [], bool $period = true): array
    {
        if ($period) {
            $periodKey = ReportPeriod::fromRequest($this->str($request, 'period'), $this->str($request, 'fromdate'), $this->str($request, 'todate'));
            [$fromdate, $todate] = ReportPeriod::range($periodKey, $this->str($request, 'fromdate'), $this->str($request, 'todate'));
        } else {
            $periodKey = null;
            $fromdate = null;
            $todate = todbdate($this->str($request, 'todate'), date('Y-m-d'));
        }

        $kind = (int) $this->str($request, 'kind');
        $metal = (int) ($this->str($request, 'metal') ?? ItemMetal::GOLD);
        $branch = $this->branchFilter($request);

        $filters = LedgerFilters::from([
            'fromdate' => $fromdate,
            'todate' => $todate,
            'branch' => $branch,
            'item' => max(0, (int) $this->str($request, 'item')),
            'karat' => mb_substr((string) $this->str($request, 'karat'), 0, 32),
            'barcode' => mb_substr((string) $this->str($request, 'barcode'), 0, 64),
            'kind' => in_array($kind, $kinds, true) ? $kind : 0,
            'metal' => in_array($metal, ItemMetal::PRICED, true) ? $metal : ItemMetal::GOLD,
        ]);

        $f = [
            'period' => $periodKey,
            'periods' => ReportPeriod::PERIODS,
            // the boxes always show the dates that are actually applied, in the legacy dd/mm/yyyy
            'fromdate' => $fromdate ? date('d/m/Y', strtotime($fromdate)) : '',
            'todate' => $period ? ($todate ? date('d/m/Y', strtotime($todate)) : '') : date('d/m/Y', strtotime($filters->to)),
            'branch' => $branch,
            'branchname' => $branch === 0 ? 'All branches' : fetchbranchname($branch),
            'item' => $filters->itemId,
            'karat' => $filters->karat,
            'barcode' => $filters->barcode,
            'kind' => $filters->kind,
            'kinds' => $kinds,
            'metal' => $filters->metal,
            'metals' => array_combine(ItemMetal::PRICED, array_map(fn ($m) => ItemMetal::label($m), ItemMetal::PRICED)),
            'rate' => $this->str($request, 'rate') ?? '',
            'periodlabel' => $period
                ? ($periodKey === 'all' ? 'All dates' : date('d/M/Y', strtotime($filters->from)).' – '.date('d/M/Y', strtotime($filters->to)))
                : 'As of '.date('d/M/Y', strtotime($filters->to)),
        ];

        return [$filters, $f];
    }

    /** The query string of the filters, for links between the gold-ledger pages. */
    protected function filterQuery(array $f, array $keys): string
    {
        $query = [];
        foreach ($keys as $key) {
            $value = $f[$key] ?? null;
            if ($value !== null && $value !== '' && $value !== 0) {
                $query[$key] = $value;
            }
        }

        return $query === [] ? '' : '?'.http_build_query($query);
    }

    /** @return list<object{id: int, name: string}> */
    protected function branches(): array
    {
        return DB::table('tbl_branch')->orderBy('id')->get(['id', 'name'])->all();
    }

    /** @return list<object{id: int, item_code: string}> */
    protected function items(): array
    {
        return DB::table('tbl_item')->orderBy('item_code')->get(['id', 'item_code'])->all();
    }

    /** @return list<string> the distinct tbl_item.karat labels */
    protected function karats(): array
    {
        return DB::table('tbl_item')->whereNotNull('karat')->where('karat', '!=', '')
            ->distinct()->orderBy('karat')->pluck('karat')->map(fn ($k) => trim((string) $k))->unique()->values()->all();
    }

    /** What every gold-ledger view gets besides its report. */
    protected function common(): array
    {
        return [
            'currency' => fetchcurrencyabb(1),
            'fw' => fn ($v) => self::weight($v),
            'fa' => fn ($v) => self::amount($v),
            'fp' => fn ($v) => self::purity($v),
            'tone' => fn ($v) => self::tone($v),
            'docurl' => fn (string $type, int $id) => self::documentUrl($type, $id),
        ];
    }
}
