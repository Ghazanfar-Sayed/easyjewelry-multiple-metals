<?php

namespace App\Filament\Pages\LoanDashboard;

use App\Models\Item;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * dashboardloan.php lower table: per non-barcodeable item, the count and
 * weights of the open loans holding it (items whose pure weight sums to 0 are
 * skipped, as in the legacy loop).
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

    public function table(Table $table): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy');

        return $table
            ->query(fn () => self::query())
            ->defaultSort('tbl_item.id')
            ->striped()
            ->paginated(false)
            ->columns([
                TextColumn::make('item_code')->label('Item Code')->weight('bold'),
                TextColumn::make('tquantity')->label('Quantity')->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, 0).' <b>Pc(s)</b>')),
                TextColumn::make('tgweight')->label('G.Weight')->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>')),
                TextColumn::make('tpweight')->label('P.Weight')->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>')),
            ]);
    }
}
