<?php

namespace App\Filament\Resources\Items\Tables;

use App\Filament\Pages\Items\NonBarcodeStock;
use App\Filament\Resources\Barcodes\BarcodeResource;
use App\Models\Item;
use App\Support\GoldLedger\ItemMetal;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "View Items" list (legacy viewitems.php): per-item stock totals for the
 * user's branch, barcoding status, view/edit/delete.
 */
class ItemsTable
{
    /** Legacy per-row stock figures: [quantity, gweight, pweight, inUse] */
    public static function stock(Item $item): array
    {
        static $cache = [];

        if (isset($cache[$item->id])) {
            return $cache[$item->id];
        }

        $sessionbranch = Legacy::sessionBranch();

        if ((int) $item->barcodeable === 1) {
            $sub = branch_scope(DB::table('tbl_item_barcode'), 'branch', $sessionbranch)
                ->where('available', 0)
                ->where('item_id', $item->id)
                ->selectRaw('sum(pweight) as tpweight, sum(gweight) as tgweight, count(id) as tquantity')
                ->first();
            $inUse = DB::table('tbl_item_barcode')->where('item_id', $item->id)->exists();

            return $cache[$item->id] = [(float) ($sub->tquantity ?? 0), (float) ($sub->tgweight ?? 0), (float) ($sub->tpweight ?? 0), $inUse];
        }

        [$quantity, $gweight, $pweight, $disabled] = fetchavailabilitynonbarcodes($item->id, $sessionbranch);

        return $cache[$item->id] = [(float) $quantity, (float) $gweight, (float) $pweight, $disabled === 'disabled'];
    }

    public static function configure(Table $table): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy', 3);

        return $table
            ->defaultSort('id')
            ->striped()
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('karat')->label('Karat')->sortable()->searchable(),
                TextColumn::make('metal')->label('Metal')->badge()->sortable()
                    ->formatStateUsing(fn ($state) => ItemMetal::label((int) $state))
                    ->color(fn ($state) => match ((int) $state) {
                        ItemMetal::GOLD => 'warning',
                        ItemMetal::SILVER, ItemMetal::PLATINUM => 'info',
                        ItemMetal::NON_METAL => 'gray',
                        default => 'danger', // unclassified: set it before the ledger goes live
                    }),
                TextColumn::make('item_code')->label('Item Code')->sortable()->searchable(),
                TextColumn::make('category.name')->label('Category')->placeholder('-')->sortable()->searchable(),
                TextColumn::make('description')->label('Description')->searchable()->wrap()->limit(60),
                TextColumn::make('standard_purity')->label('Standard Purity')->numeric(decimalPlaces: $weightAccuracy),
                TextColumn::make('actual_purity')->label('Actual Purity')->numeric(decimalPlaces: $weightAccuracy),
                TextColumn::make('taxable')->label('Taxable')->badge()
                    ->formatStateUsing(fn ($state) => (int) $state === 2 ? 'Non-Taxable' : 'Taxable')
                    ->color(fn ($state) => (int) $state === 2 ? 'gray' : 'success'),
                TextColumn::make('barcodeable')->label('Barcodeable')->badge()
                    ->formatStateUsing(fn ($state) => (int) $state === 2 ? 'Non-Barcodeable' : 'Barcodeable')
                    ->color(fn ($state) => (int) $state === 2 ? 'warning' : 'info'),
                TextColumn::make('quantity')->label('Total Quantity')
                    ->state(fn (Item $record) => number_format(self::stock($record)[0], 0).' Pc(s)'),
                TextColumn::make('gweight')->label('Total G.Weight')
                    ->state(fn (Item $record) => number_format(self::stock($record)[1], $weightAccuracy).' g'),
                TextColumn::make('pweight')->label('Total P.Weight')
                    ->state(fn (Item $record) => number_format(self::stock($record)[2], $weightAccuracy).' g'),
                TextColumn::make('status')->label('Barcoding Status')
                    ->state(fn (Item $record) => new HtmlString(checkbarcodingstatusbyitemid($record->id)))
                    ->html(),
            ])
            ->filters([
                SelectFilter::make('barcodeable')->options([1 => 'Barcodeable', 2 => 'Non-Barcodeable']),
                SelectFilter::make('taxable')->options([1 => 'Taxable', 2 => 'Non-Taxable']),
                SelectFilter::make('metal')->label('Metal')->options(ItemMetal::OPTIONS),
                SelectFilter::make('karat')->options(fn () => Item::query()->distinct()->orderBy('karat')->pluck('karat', 'karat')->all()),
                SelectFilter::make('category_id')->label('Category')->relationship('category', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                Action::make('log')
                    ->label('Log')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('info')
                    ->url(fn (Item $record) => \App\Filament\Resources\ItemAudits\ItemAuditResource::urlForDocument((int) $record->id))
                    ->visible(Legacy::role() === 1),
                Action::make('view')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('info')
                    // Barcodeable items open the Metal Barcodes list filtered on the item
                    // (legacy viewbarcodes.php?id=), the others the non-barcodeable
                    // movement page (legacy viewnonbarcodes.php?id=).
                    ->url(fn (Item $record) => (int) $record->barcodeable === 1
                        ? BarcodeResource::getUrl('index', ['filters' => ['item_id' => ['value' => $record->id]]])
                        : NonBarcodeStock::getUrl(['id' => $record->id])),
                EditAction::make(),
                DeleteAction::make()
                    // Legacy disabled the delete button once stock rows referenced the item.
                    ->disabled(fn (Item $record) => self::stock($record)[3])
                    ->tooltip(fn (Item $record) => self::stock($record)[3] ? 'Item is in use and cannot be deleted' : null)
                    ->successNotification(Notification::make()->success()->title('Item deleted')),
            ]);
    }
}
