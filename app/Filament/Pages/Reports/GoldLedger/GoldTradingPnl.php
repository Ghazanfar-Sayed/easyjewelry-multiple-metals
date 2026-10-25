<?php

namespace App\Filament\Pages\Reports\GoldLedger;

use App\Services\GoldLedger\Reports\EventReport;
use App\Services\GoldLedger\Reports\GoldTradingPnlService;
use App\Support\GoldLedger\EventKind;
use Filament\Tables\Columns\TextColumn;

/**
 * "Gold Ledger > Gold Trading P&L" — port-era page (no legacy file, README "Gold ledger"): the
 * profit or loss of buying and selling PRICED gold, in pure grams at the agreed rates against
 * their FIFO acquisition cost (App\Services\GoldLedger\Reports\GoldTradingPnlService):
 *
 *   Fix sales            gold value of the line (excl. making and VAT) − FIFO cost
 *   Sell fixings         agreed amount − FIFO cost
 *   Fix purchase returns supplier credit − FIFO cost (the returned bill's own layers first)
 *   Fix sales returns    − refund + the cost the sale took out
 *   Cost adjustments     a priced purchase re-priced after its gold was sold
 *
 * Making never enters it (that is the Making P&L), and neither does any market-value change of
 * the gold still in stock (that is the Gold Inventory Valuation). Grams sold while no priced gold
 * covered them (possible only in history, before go-live) are shown apart and excluded.
 *
 * Each line opens the FIFO layers it consumed (EventReport::allocations()).
 */
class GoldTradingPnl extends EventPnlPage
{
    protected static ?string $navigationLabel = 'Gold Trading P&L';

    protected static ?string $title = 'Gold Trading P&L';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'reports/gold-trading-pnl';

    public function getSubheading(): ?string
    {
        return 'Priced gold bought and sold, in pure grams at the agreed rates, against its FIFO acquisition cost. '
            .'Making is not part of it (see Making P&L), and neither is the market value of the gold still in stock (see Gold Inventory Valuation).';
    }

    protected function service(): EventReport
    {
        return app(GoldTradingPnlService::class);
    }

    protected function kinds(): array
    {
        return EventKind::GOLD;
    }

    protected function blocksView(): string
    {
        return 'gold-trading-pnl';
    }

    protected function blocks(): array
    {
        return $this->report();
    }

    protected function layersLabel(): string
    {
        return 'FIFO layers';
    }

    protected function layersLabels(): array
    {
        return [
            'unit' => 'Purchase rate / pure g',
            'grams' => 'Pure g',
            'line' => 'qty',
            'note' => 'The priced gold this line took out, oldest layer first, each at the rate it was bought at. '
                .'"Re-homed" layers took over a consumption from a document that was edited or deleted, at the cost frozen when it was first taken.',
        ];
    }

    protected function columns(): array
    {
        return [
            TextColumn::make('date')->label('Date'),
            $this->referenceColumn(),
            TextColumn::make('party')->label('Party')->wrap(),
            TextColumn::make('item_code')->label('Item'),
            TextColumn::make('karat')->label('Karat'),
            TextColumn::make('barcode')->label('Barcode'),
            self::cell('gross', 'Gross g')->alignEnd(),
            TextColumn::make('purity')->label('Purity')->alignEnd(),
            self::cell('qty', 'Pure g')->alignEnd(),
            self::cell('unit_price', 'Selling rate / pure g')->alignEnd(),
            self::cell('revenue', 'Gold value')->alignEnd(),
            self::cell('cost', 'FIFO cost')->alignEnd(),
            self::signedCell('realized', 'Realised P&L')->alignEnd()->weight('bold'),
            $this->flagsColumn(),
        ];
    }
}
