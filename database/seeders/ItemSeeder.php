<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\MetalType;
use App\Support\Metal;
use App\Models\VatCode;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ItemSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $items = json_decode(file_get_contents(__DIR__.'/data/items.json'), true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($items) {
            foreach ($items as $item) {
                $category = $item['category'];
                $metal = $item['metal_type'] ?? null;
                unset($item['category'], $item['metal_type']);
                $item['category_id'] = $category === null
                    ? null
                    : ItemCategory::firstOrCreate(['name' => $category])->id;
                // optional; no metal type is Gold (App\Support\Metal)
                $item['metal_type_id'] = $metal === null
                    ? Metal::GOLD
                    : MetalType::firstOrCreate(['name' => $metal])->id;
                // SR / ZR from the taxable flag, as the tbl_vat_code migration gave the existing items
                $item['vat_code_id'] ??= VatCode::presetFor((int) $item['taxable']);

                // Match by business key; source database IDs are deliberately not copied.
                Item::firstOrCreate(['item_code' => $item['item_code']], $item);
            }
        });
    }
}
