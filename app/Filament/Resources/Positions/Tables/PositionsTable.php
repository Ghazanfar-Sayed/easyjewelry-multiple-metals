<?php

namespace App\Filament\Resources\Positions\Tables;

use App\Filament\Resources\Positions\PositionResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\LegacyActions;
use App\Filament\Support\PositionMath;
use App\Models\Position;
use App\Services\Deletion\LegacyDeleter;
use App\Support\ClosingDate;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "Trading > View Positions" (legacy viewpositions.php).
 *
 * Legacy rules reproduced:
 *  - positions whose closed quantity equals the opened quantity are hidden;
 *  - remaining = quantity - closed; PnL = (actual gold rate - opening rate) x remaining
 *    (sign flipped for shorts) x 3.674, green / red;
 *  - footer: total open lots (longs - shorts) and total PnL;
 *  - Close = modalcloseposition.php (tbl_closed_position row);
 *  - Delete (ajaxdelete 32) disabled once anything was closed.
 */
class PositionsTable
{
    /** Not cached: the Close row action changes it and the table re-renders in the same request. */
    public static function closedQuantity(Position $position): float
    {
        return (float) DB::table('tbl_closed_position')->where('positionid', $position->id)->sum('quantity');
    }

    public static function remaining(Position $position): float
    {
        return (float) $position->quantity - self::closedQuantity($position);
    }

    public static function pnl(Position $position, float $actualRate): float
    {
        return PositionMath::openPnl((int) $position->type, (float) $position->metalozrate, self::remaining($position), $actualRate);
    }

    public static function openQuery(): Builder
    {
        return Position::query()
            ->whereRaw('coalesce((select sum(quantity) from tbl_closed_position where tbl_closed_position.positionid = tbl_position.id), 0) <> tbl_position.quantity');
    }

    /** [total open lots, total pnl] over the listed positions. */
    public static function totals(): array
    {
        $actualRate = fetchactualgoldrate();
        $lots = 0.0;
        $pnl = 0.0;

        foreach (self::openQuery()->get() as $position) {
            $remaining = self::remaining($position);
            if ((int) $position->type === 1) {
                $lots += $remaining;
            } elseif ((int) $position->type === 2) {
                $lots -= $remaining;
            }
            $pnl += self::pnl($position, $actualRate);
        }

        return [$lots, $pnl];
    }

    public static function pnlHtml(float $pnl, int $amountAccuracy): HtmlString
    {
        $text = number_format($pnl, $amountAccuracy).' '.e((string) fetchcurrencyabb(1));
        if ($pnl > 0) {
            return new HtmlString('<span style="color:#16a34a;font-weight:700">'.$text.'</span>');
        }
        if ($pnl < 0) {
            return new HtmlString('<span style="color:#dc2626;font-weight:700">'.$text.'</span>');
        }

        return new HtmlString('<b>'.$text.'</b>');
    }

    public static function typeColumn(string $name = 'type'): TextColumn
    {
        return TextColumn::make($name)->label('Type')->badge()
            ->formatStateUsing(fn ($state) => match ((int) $state) { 1 => 'Buy (Long)', 2 => 'Sell (Short)', default => '' })
            ->color(fn ($state) => (int) $state === 1 ? 'success' : 'danger');
    }

    public static function configure(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $rateAccuracy = (int) cfg('exchange_rate_accuracy');
        $actualRate = fetchactualgoldrate();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->whereRaw('coalesce((select sum(quantity) from tbl_closed_position where tbl_closed_position.positionid = tbl_position.id), 0) <> tbl_position.quantity'))
            ->defaultSort('id', 'desc')
            ->striped()
            ->description(function () use ($amountAccuracy, $rateAccuracy) {
                [$lots, $pnl] = self::totals();

                return new HtmlString('Total open lots: <b>'.number_format($lots, $rateAccuracy).' Ounce(s)</b> &nbsp;|&nbsp; Total PnL: '.self::pnlHtml($pnl, $amountAccuracy)->toHtml().' (actual gold rate '.number_format(fetchactualgoldrate(), $amountAccuracy).' USD)');
            })
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Position #')->sortable()->weight('bold'),
                self::typeColumn(),
                LegacyList::partyColumn(),
                TextColumn::make('reference')->label('Reference')->searchable(),
                TextColumn::make('remaining')->label('Quantity')->html()
                    ->state(fn (Position $record) => new HtmlString(number_format(self::remaining($record), $rateAccuracy).' <b>Ounce(s)</b>')),
                TextColumn::make('metalozrate')->label('Rate')->sortable()->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $amountAccuracy).' <b>USD</b>')),
                TextColumn::make('pnl')->label('PnL')->html()
                    ->state(fn (Position $record) => self::pnlHtml(self::pnl($record, $actualRate), $amountAccuracy)),
            ])
            ->filters([
                LegacyList::dateRangeFilter(),
            ])
            ->recordActions([
                Action::make('close')
                    ->authorize(fn () => PositionResource::permits('edit'))
                    ->label('Close')
                    ->icon(Heroicon::OutlinedPencil)
                    ->color('warning')
                    ->modalHeading('Close Position')
                    ->modalSubmitActionLabel('Save')
                    ->modalWidth('2xl')
                    ->fillForm(fn (Position $record) => ['quantitycloseposition' => self::remaining($record)])
                    ->schema([
                        LegacyActions::datePicker('datecloseposition', 'Date'),
                        TextInput::make('metalozratecloseposition')->label('Rate (Ounce)')
                            ->numeric()->minValue(0)->step(1 / (10 ** $rateAccuracy))->suffix('USD')->required(),
                        TextInput::make('referencecloseposition')->label('Reference')->maxLength(200),
                        TextInput::make('quantitycloseposition')->label('Quantity')
                            ->numeric()->minValue(0)->step(1 / (10 ** $rateAccuracy))->suffix('Ounce(s)')->required()
                            ->maxValue(fn (Position $record) => self::remaining($record)),
                        ClosingDateFields::passwordField(),
                    ])
                    ->action(function (Position $record, array $data, Action $action) {
                        if (! ClosingDateFields::authorize(ClosingDate::at($data['datecloseposition'] ?? null), $data['closing_password'] ?? null)) {
                            $action->halt();
                        }
                        // ModalclosepositionController::store (savecloseposition)
                        DB::table('tbl_closed_position')->insert([
                            'positionid' => $record->id,
                            'date' => todbdate($data['datecloseposition'] ?? null, '1970-01-01'),
                            'reference' => (string) ($data['referencecloseposition'] ?? ''),
                            'metalozrate' => (float) ($data['metalozratecloseposition'] ?? 0),
                            'quantity' => (float) ($data['quantitycloseposition'] ?? 0),
                        ]);
                        Notification::make()->success()->title('Position closed')->send();
                    }),
                LegacyActions::deleteAction(LegacyDeleter::POSITION, 'position')
                    ->disabled(fn (Position $record) => self::closedQuantity($record) > 0)
                    ->tooltip(fn (Position $record) => self::closedQuantity($record) > 0 ? 'Partially closed positions cannot be deleted' : null),
            ]);
    }
}
