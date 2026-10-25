<?php

namespace App\Services\GoldLedger\Reports;

use App\Support\GoldLedger\ItemMetal;
use Illuminate\Database\Query\Builder;

/**
 * The filters every gold-ledger report takes (both UIs build them from their request / filter
 * form): period, branch, item, karat, barcode, transaction type and metal.
 */
final class LedgerFilters
{
    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly ?int $branch = null,
        public readonly int $itemId = 0,
        public readonly string $karat = '',
        public readonly string $barcode = '',
        public readonly int $kind = 0,
        public readonly int $metal = ItemMetal::GOLD,
    ) {}

    /**
     * @param  array{fromdate?: mixed, todate?: mixed, branch?: mixed, item?: mixed, karat?: mixed, barcode?: mixed, kind?: mixed, metal?: mixed}  $input
     *                                                                                                                                                legacy date formats accepted; branch 0 / 'branch' / '' = all
     */
    public static function from(array $input): self
    {
        $branch = $input['branch'] ?? null;
        $branch = ($branch === null || $branch === '' || ! is_numeric($branch) || (int) $branch === 0) ? null : (int) $branch;
        $metal = (int) ($input['metal'] ?? ItemMetal::GOLD);

        return new self(
            todbdate(is_string($input['fromdate'] ?? null) ? $input['fromdate'] : null, '1970-01-01'),
            todbdate(is_string($input['todate'] ?? null) ? $input['todate'] : null, date('Y-m-d')),
            $branch,
            (int) ($input['item'] ?? 0),
            trim((string) ($input['karat'] ?? '')),
            trim((string) ($input['barcode'] ?? '')),
            (int) ($input['kind'] ?? 0),
            in_array($metal, ItemMetal::PRICED, true) ? $metal : ItemMetal::GOLD,
        );
    }

    /** Applies the filters to a query on tbl_ledger_event aliased $alias. */
    public function events(Builder $query, string $alias = 'e', bool $period = true): Builder
    {
        if ($period) {
            $query->whereBetween($alias.'.event_date', [$this->from, $this->to]);
        }
        if ($this->branch !== null) {
            $query->where($alias.'.branch', $this->branch);
        }
        if ($this->itemId > 0) {
            $query->where($alias.'.item_id', $this->itemId);
        }
        if ($this->barcode !== '') {
            $query->where($alias.'.barcode', 'like', '%'.$this->barcode.'%');
        }
        if ($this->kind > 0) {
            $query->where($alias.'.event_kind', $this->kind);
        }
        if ($this->karat !== '') {
            $query->whereIn($alias.'.item_id', fn ($q) => $q->select('id')->from('tbl_item')->where('karat', $this->karat));
        }

        return $query;
    }

    public function period(): string
    {
        return date('d/m/Y', strtotime($this->from)).' – '.date('d/m/Y', strtotime($this->to));
    }
}
