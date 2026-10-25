<?php

namespace App\Services\GoldLedger\Mapping;

use App\Support\Fifo\MarketRate;
use App\Support\GoldLedger\ItemMetal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What every mapper reads besides the document itself, read once per sync (or once for a whole
 * rebuild): the items' metal and barcodeable flag, and the gold rate on the books for a date
 * (App\Support\Fifo\MarketRate — the deemed cost of an opening without a cost of its own).
 */
final class MapperContext
{
    /** @var array<int, object{id: int, metal: int, barcodeable: int, item_code: string}> */
    private array $items = [];

    private ?MarketRate $market = null;

    private ?bool $hasMetalColumn = null;

    public function item(int $id): object
    {
        if (! isset($this->items[$id])) {
            $this->load([$id]);
        }

        return $this->items[$id] ?? (object) ['id' => $id, 'metal' => ItemMetal::UNCLASSIFIED, 'barcodeable' => 2, 'item_code' => '#'.$id];
    }

    /** @param list<int> $ids */
    public function load(array $ids): void
    {
        $ids = array_values(array_diff(array_unique(array_map('intval', $ids)), array_keys($this->items)));
        if ($ids === []) {
            return;
        }

        $this->hasMetalColumn ??= Schema::hasColumn('tbl_item', 'metal');
        $columns = ['id', 'karat', 'description', 'standard_purity', 'barcodeable', 'item_code'];
        if ($this->hasMetalColumn) {
            $columns[] = 'metal';
        }

        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table('tbl_item')->whereIn('id', $chunk)->get($columns) as $row) {
                $metal = $this->hasMetalColumn ? (int) $row->metal : ItemMetal::UNCLASSIFIED;
                if ($metal === ItemMetal::UNCLASSIFIED && ! $this->hasMetalColumn) {
                    $metal = ItemMetal::derive($row->karat, $row->description, $row->standard_purity);
                }

                $this->items[(int) $row->id] = (object) [
                    'id' => (int) $row->id,
                    'metal' => $metal,
                    'barcodeable' => (int) $row->barcodeable,
                    'item_code' => trim((string) $row->item_code),
                ];
            }
        }
    }

    /** Base-currency value of one pure gram of gold on a date, from the rates on the books. */
    public function bookRate(string $date): float
    {
        $this->market ??= new MarketRate;

        return $this->market->perGram($date);
    }

    /** Forget the item cache (an item's metal was just changed). */
    public function forget(): void
    {
        $this->items = [];
    }
}
