<?php

namespace App\Filament\Pages\LoanDashboard;

use App\Models\Item;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\HtmlString;

/**
 * dashboardloan.php lower table: per non-barcodeable item, the count and
 * weights of the open loans holding it (items whose pure weight sums to 0 are
 * skipped, as in the legacy loop).
 *
 * Added with the metal types, for a branch that trades more than one metal only: a Metal column and a
 * subtotal per metal under the quantity and weight columns (grams of different metals are never added).
 */
class CollateralItems extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Collateral Items';

    protected int|string|array $columnSpan = 'full';

    public static function query(): Builder
    {
        $sub = fn (string $expr) => '(select '.$expr.' from tbl_loan where tbl_loan.status = 0 and tbl_loan.item_id = tbl_item.id)';

        return Item::query()
            ->select('tbl_item.*')
            ->selectRaw($sub('count(id)').' as tquantity')
            ->selectRaw($sub('coalesce(sum(gweight), 0)').' as tgweight')
            ->selectRaw($sub('coalesce(sum(pweight), 0)').' as tpweight')
            ->where('barcodeable', 2)
            ->whereRaw($sub('coalesce(sum(pweight), 0)').' <> 0');
    }

    /** One line per metal of the items shown: "Gold 10.000 g". */
    public static function perMetal(string $column, int $accuracy, string $unit): Summarizer
    {
        return Summarizer::make()->label('')
            ->using(function (QueryBuilder $query) use ($column, $accuracy, $unit) {
                $totals = [];
                foreach ((clone $query)->reorder()->selectRaw('metal_type_id, SUM('.$column.') AS total')->groupBy('metal_type_id')->get() as $row) {
                    $metal = Metal::normalise($row->metal_type_id);
                    $totals[$metal] = ($totals[$metal] ?? 0.0) + (float) $row->total;
                }

                $lines = [];
                foreach (array_keys(Metal::all()) as $metal) {
                    if (array_key_exists($metal, $totals)) {
                        $lines[] = e(Metal::label($metal)).' '.number_format($totals[$metal], $accuracy).' <b>'.e($unit).'</b>';
                    }
                }

                return new HtmlString(implode('<br>', $lines));
            });
    }

    public function table(Table $table): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy');
        $showMetals = MetalDocumentSplit::shown(Legacy::sessionBranch());

        return $table
            ->query(fn () => self::query())
            ->defaultSort('tbl_item.id')
            ->striped()
            ->paginated(false)
            ->columns([
                TextColumn::make('item_code')->label('Item Code')->weight('bold'),
                TextColumn::make('metal')->label('Metal')
                    ->visible($showMetals)
                    ->state(fn (Item $record) => Metal::label($record->metal_type_id)),
                TextColumn::make('tquantity')->label('Quantity')->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, 0).' <b>Pc(s)</b>'))
                    ->summarize($showMetals ? [self::perMetal('tquantity', 0, 'Pc(s)')] : []),
                TextColumn::make('tgweight')->label('G.Weight')->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>'))
                    ->summarize($showMetals ? [self::perMetal('tgweight', $weightAccuracy, 'g')] : []),
                TextColumn::make('tpweight')->label('P.Weight')->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>'))
                    ->summarize($showMetals ? [self::perMetal('tpweight', $weightAccuracy, 'g')] : []),
            ]);
    }
}
