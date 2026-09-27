<?php

namespace App\Filament\Resources\Barcodes\Tables;

use App\Filament\Pages\Barcodes\PrintLabels;
use App\Filament\Resources\Barcodes\Support\BarcodeDocuments;
use App\Filament\Support\LegacyOptions;
use App\Models\ItemBarcode;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "Metal Barcodes" list — Filament replacement for viewbarcodes.php
 * (ViewbarcodesController): every barcode of the user's branch(es), by default
 * the available ones (?type=1 showed the unavailable ones).
 *
 * Legacy rules reproduced 1:1:
 *  - rows come from tbl_item_barcode, branch-scoped with the session sentinel
 *    and filtered on available = 0 (or 1 for ?type=1); ?id= narrowed it to one
 *    item, no ?id= meant "where item_id = item_id" (every item);
 *  - "In Date"/"In Type"/"In ID" come from tbl_item_barcode.in_type + in_ref_id
 *    (see Support\BarcodeDocuments), the out trio from out_type + out_ref_id and
 *    print "-" while the barcode is still in stock;
 *  - Purity is pweight / gweight formatted with 3 decimals and badged when > 1.000
 *    (the legacy highlight);
 *  - Available = green YES / red NO, Location = fetchlocationcode() or "Unspecified".
 *
 * Added by the Filament port (the legacy page had neither):
 *  - the Location cell is a Select that writes tbl_item_barcode.location straight
 *    away, exactly like ajax/ajaxsetitemlocation.php;
 *  - the In ID / Out ID cells link to the document the barcode came in / went out
 *    with (Metal Transfer has no single-document page, as in the legacy app);
 *  - "Print labels" (row + bulk action) hands the selected ids to the
 *    Barcodes\PrintLabels page, which runs the legacy Zebra Browser Print JS.
 */
class BarcodesTable
{
    /** Legacy ?type= → tbl_item_barcode.available. */
    public const AVAILABILITY = [
        0 => 'Available',
        1 => 'Unavailable',
    ];

    public static function configure(Table $table): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy');
        $amountAccuracy = (int) cfg('amount_accuracy');
        $currencyabb = (string) fetchcurrencyabb(1);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('id', 'desc')
            ->striped()
            ->columns([
                TextColumn::make('in_date')
                    ->label('In Date')
                    ->weight('bold')
                    ->color('danger')
                    ->state(fn (ItemBarcode $record) => self::fmtDate(BarcodeDocuments::inDate($record->in_type, $record->in_ref_id))),
                TextColumn::make('in_type')
                    ->label('In Type')
                    ->weight('bold')
                    ->state(fn (ItemBarcode $record) => BarcodeDocuments::inLabel($record->in_type)),
                TextColumn::make('in_ref_id')
                    ->label('In ID')
                    ->sortable()
                    ->searchable()
                    ->url(fn (ItemBarcode $record) => BarcodeDocuments::inUrl($record->in_type, $record->in_ref_id))
                    ->openUrlInNewTab(),
                TextColumn::make('barcode')->label('Barcode')->weight('bold')->sortable()->searchable(),
                TextColumn::make('item_code')
                    ->label('Item Code')
                    ->state(fn (ItemBarcode $record) => fetchitemcode($record->item_id)),
                TextColumn::make('description')->label('Description')->searchable()->wrap()->limit(60),
                TextColumn::make('purity_display')
                    ->label('Purity')
                    ->badge()
                    ->state(fn (ItemBarcode $record) => number_format(self::purity($record), 3))
                    ->color(fn (ItemBarcode $record) => self::purity($record) > 1.000 ? 'warning' : 'gray'),
                TextColumn::make('gweight')->label('G.Weight')->sortable()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>'))->html(),
                TextColumn::make('gweighttag')->label('G.Weight Tag')->sortable()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>'))->html(),
                TextColumn::make('remarks')->label('Remarks')->searchable()->wrap()->limit(40),
                TextColumn::make('unitmaking')->label('Unit Making')->sortable()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $amountAccuracy).' <b>'.e($currencyabb).'</b>'))->html(),
                TextColumn::make('pweight')->label('P.Weight')->sortable()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>'))->html(),
                // ajax/ajaxsetitemlocation.php: update tbl_item_barcode set location = :location where id = :id
                SelectColumn::make('location')
                    ->label('Location')
                    ->options(fn () => [0 => 'Unspecified'] + LegacyOptions::locations())
                    ->selectablePlaceholder(false)
                    ->updateStateUsing(function (ItemBarcode $record, $state) {
                        DB::table('tbl_item_barcode')->where('id', (int) $record->id)->update(['location' => (int) $state]);
                        Notification::make()->success()->title('Location updated')->send();

                        return (int) $state;
                    }),
                TextColumn::make('branch')->label('Branch')->weight('bold')
                    ->state(fn (ItemBarcode $record) => fetchbranchname($record->branch)),
                TextColumn::make('available')
                    ->label('Available')
                    ->badge()
                    ->formatStateUsing(fn ($state) => (int) $state === 0 ? 'YES' : 'NO')
                    ->color(fn ($state) => (int) $state === 0 ? 'success' : 'danger'),
                TextColumn::make('out_date')
                    ->label('Out Date')
                    ->weight('bold')
                    ->color('danger')
                    ->state(fn (ItemBarcode $record) => (int) $record->out_type === 0
                        ? '-'
                        : self::fmtDate(BarcodeDocuments::outDate($record->out_type, $record->out_ref_id))),
                TextColumn::make('out_type')
                    ->label('Out Type')
                    ->weight('bold')
                    ->state(fn (ItemBarcode $record) => BarcodeDocuments::outLabel($record->out_type)),
                TextColumn::make('out_ref_id')
                    ->label('Out ID')
                    ->sortable()
                    ->state(fn (ItemBarcode $record) => (int) $record->out_type === 0 ? '-' : $record->out_ref_id)
                    ->url(fn (ItemBarcode $record) => BarcodeDocuments::outUrl($record->out_type, $record->out_ref_id))
                    ->openUrlInNewTab(),
            ])
            ->filters([
                // legacy ?id=<item>
                SelectFilter::make('item_id')
                    ->label('Item')
                    ->searchable()
                    ->options(fn () => DB::table('tbl_item')->orderBy('item_code')->pluck('item_code', 'id')->all()),
                // legacy ?type= (0 available, 1 unavailable)
                SelectFilter::make('availability')
                    ->label('Availability')
                    ->options(self::AVAILABILITY)
                    ->default(0)
                    ->selectablePlaceholder(false)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when(
                            ($data['value'] ?? null) !== null && ($data['value'] ?? '') !== '',
                            fn (Builder $q) => $q->where('available', (int) $data['value'])
                        )),
                SelectFilter::make('branch')
                    ->label('Branch')
                    ->options(fn () => Legacy::visibleBranches()->pluck('name', 'id')->all())
                    ->visible(fn () => Legacy::branch() === 0),
                SelectFilter::make('location')
                    ->label('Location')
                    ->options(fn () => [0 => 'Unspecified'] + LegacyOptions::locations()),
            ])
            ->recordActions([
                Action::make('printLabel')
                    ->label('Print label')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('warning')
                    ->url(fn (ItemBarcode $record) => PrintLabels::getUrl(['ids' => (string) $record->id]))
                    ->openUrlInNewTab(),
            ])
            ->toolbarActions([
                BulkAction::make('printLabels')
                    ->label('Print labels')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('warning')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records, $livewire) {
                        $livewire->redirect(
                            PrintLabels::getUrl(['ids' => $records->pluck('id')->implode(',')]),
                            navigate: false,
                        );
                    }),
            ]);
    }

    /** Legacy: pweight / gweight with the division-by-zero guard. */
    public static function purity(ItemBarcode $record): float
    {
        return ((float) $record->gweight > 0) ? ((float) $record->pweight / (float) $record->gweight) : 0.0;
    }

    public static function fmtDate(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return '';
        }
        $ts = strtotime($value);

        return $ts ? date('d/M/Y', $ts) : '';
    }
}
