<?php

namespace App\Filament\Resources\Positions\Pages;

use App\Filament\Resources\Positions\PositionResource;
use App\Filament\Resources\Positions\Tables\PositionsTable;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\LegacyActions;
use App\Filament\Support\PositionMath;
use App\Models\ClosedPosition;
use App\Services\Deletion\LegacyDeleter;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "Trading > Closed Positions" (legacy closedpositions.php): every
 * tbl_closed_position row with its parent position, realised PnL
 * ((closing rate - opening rate) x quantity, flipped for shorts, x 3.674) and
 * the total; delete = ajaxdelete 33. A missing parent renders empty cells,
 * as in legacy.
 */
class ClosedPositions extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = PositionResource::class;

    protected static ?string $title = 'Closed Positions';

    protected string $view = 'filament.pages.table-page';

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['closedpositions', 'viewpositions']);
    }

    public function getBreadcrumb(): string
    {
        return 'Closed Positions';
    }

    public static function main(ClosedPosition $closed): object
    {
        static $cache = [];

        return $cache[$closed->positionid] ??= DB::table('tbl_position')->where('id', $closed->positionid)->first()
            ?? (object) ['id' => null, 'date' => null, 'type' => null, 'party' => null, 'reference' => null, 'metalozrate' => 0];
    }

    public static function pnl(ClosedPosition $closed): float
    {
        $main = self::main($closed);

        return PositionMath::closedPnl((int) $main->type, (float) $main->metalozrate, (float) $closed->metalozrate, (float) $closed->quantity);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')
                ->label('View Positions')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->url(PositionResource::getUrl('index')),
        ];
    }

    public function table(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $rateAccuracy = (int) cfg('exchange_rate_accuracy');

        return $table
            ->query(fn () => ClosedPosition::query())
            ->defaultSort('id', 'desc')
            ->striped()
            ->description(function () use ($amountAccuracy) {
                $total = 0.0;
                foreach (ClosedPosition::query()->get() as $closed) {
                    $total += self::pnl($closed);
                }

                return new HtmlString('Total PnL: '.PositionsTable::pnlHtml($total, $amountAccuracy)->toHtml());
            })
            ->columns([
                TextColumn::make('positionid')->label('Position #')->sortable()->weight('bold'),
                TextColumn::make('open_date')->label('Date')->weight('bold')->color('danger')
                    ->state(fn (ClosedPosition $record) => LegacyList::fmtDate(self::main($record)->date)),
                TextColumn::make('open_type')->label('Type')->badge()
                    ->state(fn (ClosedPosition $record) => match ((int) self::main($record)->type) { 1 => 'Buy (Long)', 2 => 'Sell (Short)', default => '' })
                    ->color(fn ($state) => $state === 'Buy (Long)' ? 'success' : 'danger'),
                TextColumn::make('party')->label('Party')
                    ->state(fn (ClosedPosition $record) => fetchpartyname(self::main($record)->party)),
                TextColumn::make('open_reference')->label('Reference')
                    ->state(fn (ClosedPosition $record) => (string) self::main($record)->reference),
                TextColumn::make('open_rate')->label('Opening Rate')->html()
                    ->state(fn (ClosedPosition $record) => new HtmlString(number_format((float) self::main($record)->metalozrate, $amountAccuracy).' <b>USD</b>')),
                LegacyList::dateColumn('date', 'Closing Date'),
                TextColumn::make('metalozrate')->label('Closing Rate')->sortable()->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $amountAccuracy).' <b>USD</b>')),
                TextColumn::make('quantity')->label('Closing Quantity')->sortable()->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $rateAccuracy).' <b>Ounce(s)</b>')),
                TextColumn::make('pnl')->label('PnL')->html()
                    ->state(fn (ClosedPosition $record) => PositionsTable::pnlHtml(self::pnl($record), $amountAccuracy)),
                TextColumn::make('reference')->label('Closing Reference')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                LegacyList::dateRangeFilter(),
            ])
            ->recordActions([
                LegacyActions::deleteAction(LegacyDeleter::CLOSED_POSITION, 'closed position'),
            ]);
    }
}
