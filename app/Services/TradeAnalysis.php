<?php

namespace App\Services;

use App\Models\PartyType;
use App\Support\Metal;
use App\Support\Stones;
use App\Support\VoidedDocument;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What one side of the trade moved in a period — the invoices (SalesAnalysisService) or the
 * purchase bills (PurchaseAnalysisService) — summed by supplier, by purity (karat), by month, by
 * item, by the party of the document (customer / supplier) or its party type, and the expenses paid
 * to those parties: the tabs added after the port to the Sales Report and the Purchase Report, in
 * both UIs.
 *
 * Every figure comes from the document lines and follows the money rules of TradingProfitService:
 *
 *  - VAT free: metal value = subtotal − totalmaking − stone_value, making = totalmaking, stones =
 *    stone_value (the line subtotal is metal value + making + stones on the retail and the wholesale
 *    pages alike, see InvoiceMath / BillMath and App\Support\Stones; net = all three);
 *    the figure keeps its historical key 'gold' but is the value of whatever metal the line holds
 *    (column "Metal Value");
 *  - the metal value counts on Fix documents only (type 2): an Unfix document prices no metal, it
 *    settles its making and leaves the weight as an open position with the party;
 *  - in the base currency at the document's own exchangerate.
 *
 * Metal types: every report takes a ?int $metal (a metal tab, App\Support\MetalTabs) and then sums
 * only the document LINES whose item is of that metal (Metal::whereItemMetal(); a line of an unknown
 * item reads as Gold), so its grams never mix metals; null = every line, exactly the figures of
 * before the metal types. Header-only money (a document's VAT and total, the expense cheques) belongs
 * to no metal: the pages show it on "All metals" only.
 *
 * A subclass names its tables (tables()) and works out the supplier of a line (supplierColumns()
 * adds what the query needs, supplierOf() turns it into a party id or a NO_SUPPLIER key); the
 * sales side also costs the making it sold (makingCostColumn()).
 */
abstract class TradeAnalysis
{
    /** Supplier ids of the lines no party can be named for. */
    public const NON_BARCODED = -1;

    public const OPENING = -4;

    public const SALES_RETURN = -7;

    public const UNKNOWN = -9;

    /** The rows of the lines without a supplier, in the order they close the By Supplier list. */
    public const NO_SUPPLIER = [self::UNKNOWN => 'Source not found'];

    /** The report the tabs belong to: "Sales" / "Purchase". */
    public const NOUN = '';

    /** The total the reports sum: "Net Sales" / "Net Purchases". */
    public const NET_LABEL = '';

    /** One document, in a sentence: "invoice" / "bill". */
    public const DOCUMENT = '';

    /** How the supplier of a line is found, in a sentence for the page. */
    public const SUPPLIER_RULE = '';

    /** The party of a document: "Customer" / "Supplier". */
    public const ROLE = '';

    /** The row of the documents without a party. */
    public const NO_PARTY = '';

    /** Which payees expensesByParty() lists, in a sentence for the page. */
    public const PAYEE_RULE = '';

    /** The tbl_transaction_currency column that ties a payment to a document, and the type of that payment. */
    public const PAYMENT = ['', 0];

    /** How each figure of a report row is measured, so both UIs print it alike. */
    public const FIGURE_UNITS = [
        'qty' => 'pieces', 'parties' => 'count', 'documents' => 'count', 'cheques' => 'count',
        'gweight' => 'g', 'pweight' => 'g',
        'gold' => 'money', 'making' => 'money', 'stones' => 'money', 'net' => 'money', 'making_cost' => 'money', 'making_profit' => 'money',
        'amount' => 'money', 'vat' => 'money', 'total' => 'money',
        'value' => 'money', 'cash' => 'money', 'received' => 'money', 'average' => 'money',
        'making_per_g' => 'per_g', 'cost_per_g' => 'per_g', 'unitmaking' => 'per_g',
        'share' => 'percent', 'margin' => 'percent',
    ];

    /** The figures in grams (and per gram): never shown on "All metals", where they would add metals together. */
    public const GRAM_FIGURES = ['gweight', 'pweight', 'purity', 'making_per_g', 'cost_per_g', 'unitmaking'];

    private const FIGURES = ['qty', 'gweight', 'pweight', 'gold', 'making', 'stones'];

    /** byParty() / byPartyType(): FIGURES and the making cost. */
    private const PARTY_FIGURES = ['documents', 'qty', 'gweight', 'pweight', 'gold', 'making', 'stones', 'making_cost'];

    /** @return array{0: string, 1: string, 2: string, 3: string, 4: string} details table, header table, header key on a line, Fix / Unfix column, tax column (1 = taxable) */
    abstract protected function tables(): array;

    /**
     * Join and select (as src_*) what supplierOf() reads, and group on it. The lines are "d", their
     * header "h", the item "i".
     */
    abstract protected function supplierColumns(Builder $query): Builder;

    /** The party id (> 0) or NO_SUPPLIER key of one summed group of lines. */
    abstract protected function supplierOf(object $group, mixed $context): int;

    /**
     * The choices of the supplier filter, parties first (by name), then the NO_SUPPLIER rows.
     *
     * @return array<int, string>
     */
    abstract public function supplierOptions(): array;

    /** Whether a payee with / without invoices and bills is one of this side's parties (expensesByParty()). */
    abstract protected function isOwnPayee(bool $hasInvoices, bool $hasBills): bool;

    /** Whatever supplierOf() needs to know about all the groups at once. */
    protected function supplierContext(Collection $groups): mixed
    {
        return null;
    }

    /** Select (summed, as making_cost) the making cost of the lines; none on this side. */
    protected function makingCostColumn(Builder $query): Builder
    {
        return $query->selectRaw('0 as making_cost');
    }

    /** Whether this side has any document with stones (withStones()), looked up once per report. */
    private ?bool $hasStones = null;

    /**
     * A report's figure columns with "stones" right after "making" when this side has any document with stones
     * (App\Support\Stones) and the report adds the stones into a money total (net / value); a book without
     * stones keeps its columns exactly as before.
     *
     * @param  list<string>  $figures
     * @return list<string>
     */
    public function withStones(array $figures): array
    {
        $making = array_search('making', $figures, true);
        if ($making === false || in_array('stones', $figures, true) || array_intersect(['net', 'value'], $figures) === []) {
            return $figures;
        }

        $this->hasStones ??= DB::table($this->tables()[1])->where('totalstonevalue', '<>', 0)->exists();
        if (! $this->hasStones) {
            return $figures;
        }

        array_splice($figures, $making + 1, 0, ['stones']);

        return $figures;
    }

    /**
     * The column title of every figure of FIGURE_UNITS.
     *
     * @return array<string, string>
     */
    public static function figureLabels(): array
    {
        return [
            'qty' => 'Quantity', 'parties' => static::ROLE.'s', 'documents' => ucfirst(static::DOCUMENT).'s', 'cheques' => 'Cheques',
            'gweight' => 'G.Weight', 'pweight' => 'P.Weight', 'gold' => 'Metal Value', 'making' => 'Making', 'stones' => 'Stones', 'net' => static::NET_LABEL,
            'making_per_g' => 'Making / g', 'unitmaking' => 'Unit Making', 'share' => 'Share',
            'making_cost' => 'Making Cost', 'cost_per_g' => 'Making / g', 'making_profit' => 'Making Profit', 'margin' => 'Margin',
            'amount' => 'Expenses', 'vat' => 'VAT', 'total' => 'Total',
            'value' => 'Amount', 'cash' => 'Cash Received', 'received' => 'Received', 'average' => 'Avg / '.ucfirst(static::DOCUMENT),
        ];
    }

    /**
     * What the By Month report can compare on: figure => label.
     *
     * @return array<string, string>
     */
    public static function measures(): array
    {
        return [
            'net' => static::NET_LABEL,
            'gweight' => 'G.Weight',
            'pweight' => 'P.Weight',
            'making' => 'Making',
            'qty' => 'Quantity',
        ];
    }

    /**
     * One row per supplier, biggest first, then the NO_SUPPLIER rows.
     *
     * @param  string|null  $fromdate  any legacy date format, empty = from the beginning
     * @param  string|null  $todate  any legacy date format, empty = today
     * @param  int|string|null  $branch  branch id, or 'branch' / 0 / null for every branch
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function bySupplier(?string $fromdate, ?string $todate, int|string|null $branch = null, ?int $metal = null): array
    {
        $rows = [];
        foreach ($this->groups($fromdate, $todate, $branch, metal: $metal) as $group) {
            $this->add($rows, $group['supplier'], $group);
        }

        $names = fetchpartynames(array_filter(array_keys($rows), fn ($id) => $id > 0));
        foreach ($rows as $id => &$row) {
            $row['id'] = $id;
            $row['label'] = $id > 0 ? trim($names[$id] ?? '') : (static::NO_SUPPLIER[$id] ?? '');
        }
        unset($row);

        $order = array_flip(array_keys(static::NO_SUPPLIER));

        return $this->finish($rows, fn (array $a, array $b) => [$a['id'] < 0, $order[$a['id']] ?? 0, -$a['net'], $a['label']]
            <=> [$b['id'] < 0, $order[$b['id']] ?? 0, -$b['net'], $b['label']]);
    }

    /**
     * One row per metal and karat (tbl_item.karat: 18, 21, 22, 24-995 … for gold, 925 … for silver):
     * the metals in their order (Gold first, Metal::all()), each in karat order, with the purity
     * actually moved (pure weight ÷ gross weight). A row carries its metal ('metal' id, 'metal_label'
     * name) so "All metals" can name it; 'id' and 'label' are the karat.
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function byPurity(?string $fromdate, ?string $todate, int|string|null $branch = null, ?int $metal = null): array
    {
        $rows = [];
        $keys = [];
        foreach ($this->groups($fromdate, $todate, $branch, metal: $metal) as $group) {
            $key = $group['metal'].'|'.$group['karat'];
            $this->add($rows, $key, $group);
            $keys[$key] = [$group['metal'], $group['karat']];
        }

        $options = Metal::options();
        $order = array_flip(array_keys(Metal::all()));
        foreach ($rows as $key => &$row) {
            [$id, $karat] = $keys[$key];
            $row['id'] = (string) $karat;
            $row['label'] = (string) $karat;
            $row['metal'] = $id;
            $row['metal_label'] = Metal::label($id, $options);
            $row['metal_order'] = $order[$id] ?? PHP_INT_MAX;
        }
        unset($row);

        return $this->finish($rows, fn (array $a, array $b) => $a['metal_order'] <=> $b['metal_order'] ?: strnatcmp($a['label'], $b['label']));
    }

    /**
     * One row per item, biggest first; optionally only the lines of one supplier (a party id or a
     * NO_SUPPLIER key) and / or one karat — the drill-down of the other reports.
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function byItem(?string $fromdate, ?string $todate, int|string|null $branch = null, ?int $supplier = null, ?string $karat = null, ?int $metal = null): array
    {
        $rows = [];
        foreach ($this->groups($fromdate, $todate, $branch, $karat, metal: $metal) as $group) {
            if ($supplier !== null && $group['supplier'] !== $supplier) {
                continue;
            }

            $this->add($rows, $group['item_id'], $group);
            $rows[$group['item_id']] += [
                'id' => $group['item_id'],
                'label' => $group['item_code'],
                'description' => $group['description'],
                'karat' => $group['karat'],
            ];
        }

        return $this->finish($rows, fn (array $a, array $b) => [-$a['net'], $a['label']] <=> [-$b['net'], $b['label']]);
    }

    /**
     * One row per calendar month of the range, oldest first, each compared on $measure (a
     * measures() key) with the row before — the first row with the whole month before it — and
     * with the same days a year earlier; optionally only one supplier (as byItem()) and / or one
     * karat.
     *
     * A month the range covers only in part (its first or last) is summed over the covered days and
     * labelled with them, and last year's figure covers exactly those days too, so a month to date
     * is never set against a whole month of last year.
     *
     * @param  string|null  $fromdate  any legacy date format, empty = the 1st of the month eleven
     *                                 months before To (the last 12 months)
     * @param  string|null  $todate  any legacy date format, empty = today
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, mixed>, measure: string, from: string, to: string}
     */
    public function byMonth(?string $fromdate, ?string $todate, int|string|null $branch = null, ?int $supplier = null, ?string $karat = null, string $measure = 'net', ?int $metal = null): array
    {
        $measure = isset(static::measures()[$measure]) ? $measure : 'net';
        $to = todbdate($todate, date('Y-m-d'));
        $from = todbdate($fromdate, null) ?? Carbon::parse($to)->startOfMonth()->subMonthsNoOverflow(11)->toDateString();

        $result = ['rows' => [], 'totals' => [], 'measure' => $measure, 'from' => $from, 'to' => $to];
        if ($from > $to) {
            return $result;
        }

        $first = Carbon::parse($from)->startOfMonth();
        $current = $this->monthlySums($from, $to, $branch, $supplier, $karat, $metal);
        $lastYear = $this->monthlySums(self::yearBefore($from), self::yearBefore($to), $branch, $supplier, $karat, $metal);
        $before = $this->monthlySums($first->copy()->subMonthNoOverflow()->toDateString(), $first->copy()->subDay()->toDateString(), $branch, $supplier, $karat, $metal);

        $previous = $this->derive(reset($before) ?: $this->zero());
        $totals = $this->zero();

        for ($month = $first; $month->toDateString() <= $to; $month = $month->copy()->addMonthNoOverflow()) {
            $start = max($from, $month->toDateString());
            $end = min($to, $month->copy()->endOfMonth()->toDateString());
            $partial = $start !== $month->toDateString() || $end !== $month->copy()->endOfMonth()->toDateString();

            $sums = $current[$month->format('Y-m')] ?? $this->zero();
            foreach (self::FIGURES as $figure) {
                $totals[$figure] += $sums[$figure];
            }

            $row = $this->derive($sums);
            $ago = $this->derive($lastYear[$month->copy()->subYearNoOverflow()->format('Y-m')] ?? $this->zero());

            $result['rows'][] = $row + [
                'id' => $month->format('Y-m'),
                'label' => $month->format('F Y').($partial ? ' ('.(int) substr($start, 8).'–'.(int) substr($end, 8).')' : ''),
                'from' => $start,
                'to' => $end,
                'previous' => $previous[$measure],
                'previous_change' => self::change($row[$measure], $previous[$measure]),
                'last_year' => $ago[$measure],
                'last_year_change' => self::change($row[$measure], $ago[$measure]),
            ];

            $previous = $row;
        }

        $totals = $this->derive($totals);
        $agoTotals = $this->zero();
        foreach ($lastYear as $sums) {
            foreach (self::FIGURES as $figure) {
                $agoTotals[$figure] += $sums[$figure];
            }
        }
        $agoTotals = $this->derive($agoTotals);

        foreach ($result['rows'] as &$row) {
            $row['share'] = $totals['net'] != 0 ? $row['net'] / $totals['net'] : 0.0;
        }
        unset($row);

        $result['totals'] = $totals + [
            'share' => $totals['net'] != 0 ? 1.0 : 0.0,
            'last_year' => $agoTotals[$measure],
            'last_year_change' => self::change($totals[$measure], $agoTotals[$measure]),
        ];

        return $result;
    }

    /** "+12.5 %" / "−8.0 %", "new" when there was nothing to compare with, "—" when neither moved. */
    public static function changeLabel(?float $change, float|int $current): string
    {
        if ($change === null) {
            return $current != 0 ? 'new' : '—';
        }

        return ($change < 0 ? '−' : '+').number_format(abs($change) * 100, 1).' %';
    }

    /** The relative change from $base to $current, null when $base is 0. */
    public static function change(float $current, float $base): ?float
    {
        return $base != 0 ? ($current - $base) / abs($base) : null;
    }

    /** @return array<string, string> karat => karat (only of the items of $metal when given) */
    public function karatOptions(?int $metal = null): array
    {
        $karats = Metal::whereMetal(DB::table('tbl_item'), $metal)->distinct()->pluck('karat')->map(fn ($k) => (string) $k)->all();
        natsort($karats);

        return array_combine($karats, $karats);
    }

    /** The label of a supplier filter value (party name or NO_SUPPLIER row). */
    public function supplierLabel(int $supplier): string
    {
        return $supplier > 0 ? trim((string) fetchpartyname($supplier)) : (static::NO_SUPPLIER[$supplier] ?? '');
    }

    /**
     * One row per party of the documents (the customer of an invoice, the supplier of a bill),
     * optionally only those of one party type (tbl_party.type), biggest first — on $order: 'net' or
     * 'making_profit'. Next to the usual figures every row has its documents, the Fix / Unfix
     * split (fix_* / unfix_*, Fixed % = fix P.Weight ÷ P.Weight), and the making cost of what it
     * took out of stock with the making profit and margin (sales; 0 on the purchase side), its
     * first and last document date, and the party's nationality.
     *
     * Repeat parties: $minDocuments keeps the parties with at least that many documents (the
     * documents without a party are then left out), $nationality those of one nationality.
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function byParty(?string $fromdate, ?string $todate, int|string|null $branch = null, ?int $type = null, string $order = 'net', int $minDocuments = 0, ?string $nationality = null, ?int $metal = null): array
    {
        $parties = $this->partySums($fromdate, $todate, $branch, $metal);
        $details = self::partyDetails(array_keys($parties));

        $rows = [];
        foreach ($parties as $party => $sums) {
            $detail = $details[$party] ?? null;
            if (($type === null || (int) ($detail->type ?? 0) === $type)
                && ($minDocuments === 0 || ($party > 0 && $sums['documents'] >= $minDocuments))
                && ($nationality === null || self::nationalityOf($detail) === $nationality)) {
                $rows[$party] = $sums;
            }
        }

        $names = fetchpartynames(array_filter(array_keys($rows)));
        foreach ($rows as $party => &$row) {
            $detail = $details[$party] ?? null;
            $row['id'] = $party;
            $row['label'] = $party > 0 ? trim($names[$party] ?? '') : static::NO_PARTY;
            $row['type'] = self::typeName((int) ($detail->type ?? 0));
            $row['nationality'] = self::nationalityOf($detail);
        }
        unset($row);

        return $this->finish($rows, fn (array $a, array $b) => [-$a[$order], $a['label']] <=> [-$b[$order], $b['label']], self::PARTY_FIGURES);
    }

    /**
     * One row per party type of the documents' parties (Retail, Business …, "No type"), biggest
     * first, with the number of parties behind it; the same figures as byParty().
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function byPartyType(?string $fromdate, ?string $todate, int|string|null $branch = null, ?int $metal = null): array
    {
        $parties = $this->partySums($fromdate, $todate, $branch, $metal);
        $types = self::partyTypes(array_keys($parties));

        $rows = [];
        foreach ($parties as $party => $sums) {
            $type = $types[$party] ?? 0;
            $rows[$type] ??= array_fill_keys([...self::PARTY_FIGURES, 'parties'], 0.0);
            foreach (self::PARTY_FIGURES as $figure) {
                $rows[$type][$figure] += $sums[$figure];
            }
            $rows[$type]['parties']++;
        }

        foreach ($rows as $type => &$row) {
            $row['id'] = $type;
            $row['label'] = self::typeName($type);
        }
        unset($row);

        return $this->finish($rows, fn (array $a, array $b) => [-$a['net'], $a['label']] <=> [-$b['net'], $b['label']], [...self::PARTY_FIGURES, 'parties']);
    }

    /**
     * One row per nationality of the documents' parties (tbl_party.nationality, as typed; "" when
     * none is recorded), biggest first, with the number of parties behind it.
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function byNationality(?string $fromdate, ?string $todate, int|string|null $branch = null, ?int $metal = null): array
    {
        $parties = $this->partySums($fromdate, $todate, $branch, $metal);
        $details = self::partyDetails(array_keys($parties));

        $rows = [];
        foreach ($parties as $party => $sums) {
            $nationality = self::nationalityOf($details[$party] ?? null);
            $rows[$nationality] ??= array_fill_keys([...self::PARTY_FIGURES, 'parties'], 0.0);
            foreach (self::PARTY_FIGURES as $figure) {
                $rows[$nationality][$figure] += $sums[$figure];
            }
            $rows[$nationality]['parties']++;
        }

        foreach ($rows as $nationality => &$row) {
            $row['id'] = (string) $nationality;
            $row['label'] = $nationality !== '' ? (string) $nationality : 'Not recorded';
        }
        unset($row);

        return $this->finish($rows, fn (array $a, array $b) => [$a['id'] === '', -$a['net'], $a['label']] <=> [$b['id'] === '', -$b['net'], $b['label']], [...self::PARTY_FIGURES, 'parties']);
    }

    /** The nationalities recorded on the parties, for the nationality filter. @return array<string, string> */
    public function nationalityOptions(): array
    {
        $nationalities = DB::table('tbl_party')->distinct()->pluck('nationality')
            ->map(fn ($n) => trim((string) $n))->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        return array_combine($nationalities, $nationalities);
    }

    /**
     * One row per document of the range, oldest first, optionally only Fix (2) or Unfix (1) ones
     * ($type) and only those worth at least $minValue: its figures (as byParty()), its VAT (the VAT
     * Report's figure, see VatRegisterService), its value — what the party is charged, the Fix
     * document's total and the Unfix document's total making, in the base currency — what was
     * received / paid against it (PAYMENT, any currency at today's rate) and how much of that in
     * cash (method 1), and the party's nationality, ID and residence.
     *
     * With $metal: only the documents holding a line of that metal, their qty / grams / metal value /
     * making from those lines only; 'vat', 'value' (and so $minValue), 'received' and 'cash' stay the
     * whole document's — header money, which the pages show on "All metals" only.
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function byDocument(?string $fromdate, ?string $todate, int|string|null $branch = null, ?int $type = null, ?float $minValue = null, ?int $metal = null): array
    {
        [$details, $header, $parent, $typeColumn, $taxColumn] = $this->tables();

        $query = DB::table($details.' as d')
            ->join($header.' as h', fn ($join) => VoidedDocument::notVoided($join->on('h.id', '=', 'd.'.$parent), 'h'))
            ->whereBetween('h.date', $this->range($fromdate, $todate))
            ->when($type !== null, fn ($query) => $query->where('h.'.$typeColumn, $type))
            ->groupBy('h.id')
            ->selectRaw("h.id, max(h.date) as date, max(h.created_at) as created_at, max(h.party) as party, max(h.{$typeColumn}) as doctype, max(h.exchangerate) as rate,"
                .' sum(d.quantity) as qty, sum(d.gweight) as gweight, sum(d.pweight) as pweight,'
                ." sum(case when h.{$typeColumn} = 2 then ".Stones::lineMetalSql('d').' else 0 end) as gold,'
                .' sum(d.totalmaking) as making, sum(coalesce(d.stone_value, 0)) as stones,'
                ." max(case when h.{$taxColumn} <> 1 then 0 when h.{$typeColumn} = 2 then h.total - h.subtotal + h.roundoff else ".Stones::makingVatSql('h').' end) as vat,'
                ." max(case when h.{$typeColumn} = 2 then h.total else h.totalmaking end) as value");

        Metal::whereItemMetal($query, $metal, 'd.item_id');

        $documents = branch_scope($query, 'h.branch', $branch)->orderBy('date')->orderBy('created_at')->orderBy('h.id')->get()
            ->map(function (object $document): array {
                $row = ['id' => (int) $document->id, 'date' => (string) $document->date, 'created_at' => (string) $document->created_at, 'party' => (int) $document->party, 'fix' => (int) $document->doctype === 2 ? 'Fix' : 'Unfix'];
                foreach (['qty', 'gweight', 'pweight'] as $figure) {
                    $row[$figure] = (float) $document->{$figure};
                }
                foreach (['gold', 'making', 'stones', 'vat', 'value'] as $figure) {
                    $row[$figure] = (float) $document->{$figure} * (float) $document->rate;
                }

                return $row;
            })
            ->filter(fn (array $row): bool => $minValue === null || $row['value'] >= $minValue)
            ->values()->all();

        $payments = $this->documentPayments(array_column($documents, 'id'));
        $details = self::partyDetails(array_column($documents, 'party'));
        $names = fetchpartynames(array_filter(array_column($documents, 'party')));

        $rows = [];
        foreach ($documents as $row) {
            $detail = $details[$row['party']] ?? null;
            $rows[] = $row + ($payments[$row['id']] ?? ['received' => 0.0, 'cash' => 0.0]) + [
                'document' => ucfirst(static::DOCUMENT).' #'.$row['id'],
                'label' => $row['party'] > 0 ? trim($names[$row['party']] ?? '') : static::NO_PARTY,
                'nationality' => self::nationalityOf($detail),
                'pid' => trim((string) ($detail->pid ?? '')),
                'residence' => trim((string) ($detail->resedentialstatus ?? '')),
            ];
        }

        return $this->finish(
            $rows,
            fn (array $a, array $b): int => [$a['date'], $a['created_at'], $a['id']] <=> [$b['date'], $b['created_at'], $b['id']],
            ['qty', 'gweight', 'pweight', 'gold', 'making', 'stones', 'vat', 'value', 'received', 'cash'],
            'value',
        );
    }

    /**
     * document => ['received' => …, 'cash' => …]: the payments tied to the documents (PAYMENT), in
     * the base currency at today's rate, and the part of them made in cash (method 1).
     *
     * @return array<int, array{received: float, cash: float}>
     */
    private function documentPayments(array $ids): array
    {
        [$column, $type] = static::PAYMENT;
        $payments = [];
        if ($column === '') {
            return $payments;
        }

        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = DB::table('tbl_transaction_currency as tc')
                ->leftJoin('tbl_currency as c', 'c.id', '=', 'tc.currency')
                ->whereIn('tc.'.$column, $chunk)
                ->where('tc.type', $type)
                ->groupBy('tc.'.$column)
                ->selectRaw("tc.{$column} as document,"
                    .' sum(tc.amount * coalesce(c.exchange_rate, 1)) as received,'
                    .' sum(case when tc.method = 1 then tc.amount * coalesce(c.exchange_rate, 1) else 0 end) as cash')
                ->get();
            foreach ($rows as $row) {
                $payments[(int) $row->document] = ['received' => (float) $row->received, 'cash' => (float) $row->cash];
            }
        }

        return $payments;
    }

    /**
     * The expenses paid to each of this side's parties in the range (isOwnPayee(): customers on the
     * sales side, suppliers on the purchase side), biggest first: the cheque lines (tbl_expense)
     * whose payee is the party and whose account is an Expense account (tbl_account.type 2 — the
     * account a cheque charges is `bank_account`, see TradingProfitService::accountMovement()),
     * VAT free in the base currency at the cheque's rate, in the branch of the cheque. A cheque
     * without a party is on no list.
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function expensesByParty(?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        $figures = ['cheques', 'amount', 'vat'];
        $accounts = DB::table('tbl_account')->where('type', 2)->pluck('id')->all();

        $query = DB::table('tbl_expense as e')
            ->join('tbl_expense_main as m', 'm.id', '=', 'e.expense_id')
            ->whereBetween('e.date', $this->range($fromdate, $todate))
            ->whereIn('e.bank_account', $accounts)
            ->where('e.party', '>', 0)
            ->groupBy('e.party')
            ->selectRaw('e.party, count(distinct e.expense_id) as cheques,'
                .' sum(e.subtotal * e.exchangerate) as amount, sum(e.vat * e.exchangerate) as vat');

        $groups = $accounts === [] ? collect() : branch_scope($query, 'm.branch', $branch)->get();
        $ids = $groups->pluck('party')->map(fn ($id) => (int) $id)->all();
        $invoiced = self::partiesIn('tbl_invoice', $ids);
        $billed = self::partiesIn('tbl_bill', $ids);
        $types = self::partyTypes($ids);
        $names = fetchpartynames($ids);

        $rows = [];
        foreach ($groups as $group) {
            $party = (int) $group->party;
            if (! $this->isOwnPayee(isset($invoiced[$party]), isset($billed[$party]))) {
                continue;
            }

            $rows[$party] = array_map('floatval', array_intersect_key((array) $group, array_flip($figures))) + [
                'id' => $party,
                'label' => trim($names[$party] ?? ''),
                'type' => self::typeName($types[$party] ?? 0),
            ];
        }

        return $this->finish($rows, fn (array $a, array $b) => [-$a['amount'], $a['label']] <=> [-$b['amount'], $b['label']], $figures, 'amount');
    }

    /** The parties of $ids by name, then the NO_SUPPLIER rows: what supplierOptions() returns. */
    protected function partyOptions(Collection $ids): array
    {
        $ids = $ids->map(fn ($id) => (int) $id)->filter(fn (int $id) => $id > 0)->unique();

        $names = array_map('trim', fetchpartynames($ids));
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names + static::NO_SUPPLIER;
    }

    // ---------------------------------------------------------------- the lines

    /** [from, to] as Y-m-d: empty From = from the beginning, empty To = today. */
    protected function range(?string $fromdate, ?string $todate): array
    {
        return [todbdate($fromdate, '1970-01-01'), todbdate($todate, date('Y-m-d'))];
    }

    /**
     * The document lines of the range summed per item and per whatever supplierColumns() groups
     * on, each with its supplier resolved.
     *
     * @param  bool  $monthly  also split per calendar month ('month' => 'Y-m')
     * @return array<int, array<string, mixed>>
     */
    private function groups(?string $fromdate, ?string $todate, int|string|null $branch, ?string $karat = null, bool $monthly = false, ?int $metal = null): array
    {
        [$details, $header, $parent, $type] = $this->tables();

        $query = DB::table($details.' as d')
            ->join($header.' as h', fn ($join) => VoidedDocument::notVoided($join->on('h.id', '=', 'd.'.$parent), 'h'))
            ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->whereBetween('h.date', $this->range($fromdate, $todate))
            ->when($karat !== null, fn ($query) => $query->where('i.karat', $karat))
            ->groupBy('d.item_id', 'src_month')
            ->selectRaw('d.item_id,'
                .($monthly ? " date_format(h.date, '%Y-%m')" : " ''").' as src_month,'
                .' max(i.item_code) as item_code, max(i.description) as description, max(i.karat) as karat, max(i.metal_type_id) as metal_type_id,'
                .' sum(d.quantity) as qty, sum(d.gweight) as gweight, sum(d.pweight) as pweight,'
                ." sum(case when h.{$type} = 2 then ".Stones::lineMetalSql('d').' * h.exchangerate else 0 end) as gold,'
                .' sum(d.totalmaking * h.exchangerate) as making,'
                .' sum(coalesce(d.stone_value, 0) * h.exchangerate) as stones');

        Metal::whereItemMetal($query, $metal, 'd.item_id');

        $groups = branch_scope($this->supplierColumns($query), 'h.branch', $branch)->get();
        $context = $this->supplierContext($groups);
        $metals = Metal::options();

        return $groups->map(fn (object $group): array => [
            'item_id' => (int) $group->item_id,
            'item_code' => (string) ($group->item_code ?? ''),
            'description' => (string) ($group->description ?? ''),
            'karat' => (string) ($group->karat ?? ''),
            'metal' => Metal::normalise($group->metal_type_id ?? null, $metals),
            'month' => (string) $group->src_month,
            'supplier' => $this->supplierOf($group, $context),
        ] + array_map('floatval', array_intersect_key((array) $group, array_flip(self::FIGURES))))->all();
    }

    /**
     * party => the PARTY_FIGURES of the lines of the range (the party of the document; 0 = none).
     *
     * @return array<int, array<string, float>>
     */
    private function partySums(?string $fromdate, ?string $todate, int|string|null $branch, ?int $metal = null): array
    {
        [$details, $header, $parent, $type] = $this->tables();

        $query = DB::table($details.' as d')
            ->join($header.' as h', fn ($join) => VoidedDocument::notVoided($join->on('h.id', '=', 'd.'.$parent), 'h'))
            ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->whereBetween('h.date', $this->range($fromdate, $todate))
            ->groupBy('h.party', 'doctype')
            ->selectRaw("h.party, h.{$type} as doctype, count(distinct h.id) as documents, min(h.date) as first, max(h.date) as last,"
                .' sum(d.quantity) as qty, sum(d.gweight) as gweight, sum(d.pweight) as pweight,'
                .' sum('.Stones::lineMetalSql('d').' * h.exchangerate) as metal,'
                .' sum(d.totalmaking * h.exchangerate) as making,'
                .' sum(coalesce(d.stone_value, 0) * h.exchangerate) as stones');

        Metal::whereItemMetal($query, $metal, 'd.item_id');

        $sums = [];
        foreach (branch_scope($this->makingCostColumn($query), 'h.branch', $branch)->get() as $group) {
            $party = (int) $group->party;
            $fix = (int) $group->doctype === 2;
            $gold = $fix ? (float) $group->metal : 0.0;

            $sums[$party] ??= array_fill_keys(self::PARTY_FIGURES, 0.0) + ['first' => (string) $group->first, 'last' => (string) $group->last];
            $sums[$party]['first'] = min($sums[$party]['first'], (string) $group->first);
            $sums[$party]['last'] = max($sums[$party]['last'], (string) $group->last);
            foreach (['documents', 'qty', 'gweight', 'pweight', 'making', 'stones', 'making_cost'] as $figure) {
                $sums[$party][$figure] += (float) $group->{$figure};
            }
            $sums[$party]['gold'] += $gold;
        }

        return $sums;
    }

    /**
     * party => tbl_party.type of $ids (a party without a row is left out).
     *
     * @return array<int, int>
     */
    protected static function partyTypes(array $ids): array
    {
        $types = [];
        foreach (array_chunk(array_filter($ids), 1000) as $chunk) {
            foreach (DB::table('tbl_party')->whereIn('id', $chunk)->pluck('type', 'id') as $id => $type) {
                $types[(int) $id] = (int) $type;
            }
        }

        return $types;
    }

    /**
     * party => (object) type, nationality, pid, resedentialstatus of $ids (a party without a row is left out).
     *
     * @return array<int, object>
     */
    protected static function partyDetails(array $ids): array
    {
        $details = [];
        foreach (array_chunk(array_values(array_unique(array_filter(array_map('intval', $ids)))), 1000) as $chunk) {
            foreach (DB::table('tbl_party')->whereIn('id', $chunk)->get(['id', 'type', 'nationality', 'pid', 'resedentialstatus']) as $row) {
                $details[(int) $row->id] = $row;
            }
        }

        return $details;
    }

    /** The nationality of a partyDetails() row as typed, "" when none is recorded. */
    protected static function nationalityOf(?object $detail): string
    {
        return trim((string) ($detail->nationality ?? ''));
    }

    /** The name of a party type, "No type" for none. */
    protected static function typeName(int $type): string
    {
        return $type > 0 ? PartyType::name($type) : 'No type';
    }

    /**
     * party => true for each of $ids that has a document in $table.
     *
     * @return array<int, true>
     */
    private static function partiesIn(string $table, array $ids): array
    {
        $found = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (VoidedDocument::notVoided(DB::table($table))->whereIn('party', $chunk)->distinct()->pluck('party') as $party) {
                $found[(int) $party] = true;
            }
        }

        return $found;
    }

    /**
     * month ('Y-m') => the summed figures of the lines of the range.
     *
     * @return array<string, array<string, float>>
     */
    private function monthlySums(string $from, string $to, int|string|null $branch, ?int $supplier, ?string $karat, ?int $metal = null): array
    {
        $sums = [];
        foreach ($this->groups($from, $to, $branch, $karat, monthly: true, metal: $metal) as $group) {
            if ($supplier === null || $group['supplier'] === $supplier) {
                $this->add($sums, $group['month'], $group);
            }
        }

        return $sums;
    }

    /** The same day a year earlier (29 Feb → 28 Feb). */
    private static function yearBefore(string $date): string
    {
        return Carbon::parse($date)->subYearNoOverflow()->toDateString();
    }

    // ---------------------------------------------------------------- summing

    /** @return array<string, float> */
    private function zero(): array
    {
        return array_fill_keys(self::FIGURES, 0.0);
    }

    private function add(array &$rows, int|string $key, array $group): void
    {
        $rows[$key] ??= $this->zero();

        foreach (self::FIGURES as $figure) {
            $rows[$key][$figure] += $group[$figure];
        }
    }

    /**
     * The derived figures and the share (of $shareOf) of every row, the rows in $order, and the
     * totals row (the sum of $figures, derived the same way).
     *
     * @param  array<int|string, array<string, mixed>>  $rows
     * @param  array<int, string>  $figures
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    protected function finish(array $rows, callable $order, array $figures = self::FIGURES, string $shareOf = 'net'): array
    {
        $totals = array_fill_keys($figures, 0.0);
        foreach ($rows as $row) {
            foreach ($figures as $figure) {
                $totals[$figure] += $row[$figure];
            }
        }
        $totals = $this->derive($totals);

        $rows = array_map(function (array $row) use ($totals, $shareOf): array {
            $row = $this->derive($row);
            $row['share'] = $totals[$shareOf] != 0 ? $row[$shareOf] / $totals[$shareOf] : 0.0;

            return $row;
        }, $rows);

        usort($rows, $order);

        return ['rows' => $rows, 'totals' => $totals + ['share' => $totals[$shareOf] != 0 ? 1.0 : 0.0]];
    }

    /** The figures worked out from the summed ones a row has. */
    private function derive(array $row): array
    {
        $ratio = fn (string $of, string $to): float => ($row[$to] ?? 0) != 0 ? ($row[$of] ?? 0) / $row[$to] : 0.0;

        if (isset($row['gold'], $row['making'])) {
            $row['net'] = $row['gold'] + $row['making'] + ($row['stones'] ?? 0.0);
        }
        if (isset($row['gweight'])) {
            $row['making_per_g'] = $ratio('making', 'gweight');
            $row['cost_per_g'] = $ratio('making_cost', 'gweight');
            $row['purity'] = $ratio('pweight', 'gweight');
        }
        if (isset($row['making'], $row['making_cost'])) {
            $row['making_profit'] = $row['making'] - $row['making_cost'];
            $row['margin'] = $row['making'] != 0 ? $row['making_profit'] / $row['making'] : 0.0;
        }
        if (isset($row['documents'], $row['net'])) {
            $row['average'] = $row['documents'] != 0 ? $row['net'] / $row['documents'] : 0.0;
        }
        if (isset($row['amount'])) {
            $row['total'] = $row['amount'] + $row['vat'];
        }

        return $row;
    }
}
