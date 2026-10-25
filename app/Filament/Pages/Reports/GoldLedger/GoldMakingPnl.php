<?php

namespace App\Filament\Pages\Reports\GoldLedger;

use App\Services\GoldLedger\Reports\EventReport;
use App\Services\GoldLedger\Reports\MakingPnlService;
use App\Support\GoldLedger\EventKind;
use Filament\Tables\Columns\TextColumn;

/**
 * "Gold Ledger > Making P&L" — port-era page (no legacy file, README "Gold ledger"): the making
 * charges earned against the making cost of the very piece / weight they were earned on
 * (App\Services\GoldLedger\Reports\MakingPnlService):
 *
 *   Making on sales           making charged on the line (after any discount, VAT-free)
 *                             − the acquired making of the piece sold (barcode: its own layer;
 *                               weight stock: FIFO by gross gram)
 *   Making on sales returns   − making refunded + the making cost restored
 *   Making on purchase returns, exchanges, metal paid out, variances: on their own lines
 *
 * The making cost is what the company PAID for the making of purchased jewellery — this is not a
 * manufacturing profit (manufacturing is not built yet). A metal revaluation re-states the live
 * making rate of stock but never this recorded cost. Gold never enters it.
 *
 * The legacy "Making PnL By Barcode" page (Reports\MakingPnlByBarcode) is a different, unchanged
 * report: it costs every sold barcode at its live unitmaking.
 */
class GoldMakingPnl extends EventPnlPage
{
    protected static ?string $navigationLabel = 'Making P&L';

    protected static ?string $title = 'Making P&L';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'reports/gold-making-pnl';

    public function getSubheading(): ?string
    {
        return 'Making charges earned against the acquired making of the purchased jewellery they were earned on — what the company paid for that making, '
            .'not a manufacturing profit. A metal revaluation never changes this recorded cost. Gold is not part of it (see Gold Trading P&L).';
    }

    protected function service(): EventReport
    {
        return app(MakingPnlService::class);
    }

    protected function kinds(): array
    {
        return EventKind::MAKING;
    }

    protected function blocksView(): string
    {
        return 'gold-making-pnl';
    }

    protected function blocks(): array
    {
        return $this->report();
    }

    protected function layersLabel(): string
    {
        return 'Cost layers';
    }

    protected function layersLabels(): array
    {
        return [
            'unit' => 'Making cost / gross g',
            'grams' => 'Gross g',
            'line' => 'gross',
            'note' => 'The making this line was costed at: a barcode piece takes its own layer, weight stock the oldest layers of the item by gross gram. '
                .'The rate is the making the company paid, not the live making rate of the stock.',
        ];
    }

    protected function columns(): array
    {
        return [
            TextColumn::make('date')->label('Date'),
            $this->referenceColumn(),
            TextColumn::make('party')->label('Party')->wrap()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('item_code')->label('Item'),
            TextColumn::make('barcode')->label('Barcode'),
            self::cell('gross', 'Gross g')->alignEnd(),
            self::cell('per_gross', 'Making rate / gross g')->alignEnd(),
            self::cell('revenue', 'Making revenue')->alignEnd(),
            self::cell('cost', 'Making cost')->alignEnd(),
            self::cell('carried', 'Carried to new pieces')->alignEnd()->toggleable(),
            self::signedCell('realized', 'Making P&L')->alignEnd()->weight('bold'),
            $this->flagsColumn(),
        ];
    }
}
