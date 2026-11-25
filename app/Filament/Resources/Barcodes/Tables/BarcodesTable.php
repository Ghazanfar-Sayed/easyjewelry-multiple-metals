<?php

namespace App\Filament\Resources\Barcodes\Tables;

use App\Filament\Pages\Barcodes\BarcodeHistory;
use App\Filament\Pages\Barcodes\PrintLabels;
use App\Filament\Pages\ChangeLocation;
use App\Filament\Resources\Barcodes\Support\BarcodeDocuments;
use App\Filament\Support\LegacyOptions;
use App\Models\ItemBarcode;
use App\Support\Legacy;
use App\Support\Metal;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Metal Barcodes" list — Filament replacement for viewbarcodes.php
 * (ViewbarcodesController): every barcode of the user's branch(es), by default
 * the available ones (?type=1 showed the unavailable ones).
 *
 * Legacy rules reproduced 1:1:
 *  - rows come from tbl_item_barcode, branch-scoped with the session sentinel
 *    and filtered on available = 0 (or 1 for ?type=1) — here two separate pages,
 *    Pages\ListBarcodes and Pages\ListUnavailableBarcodes; ?id= narrowed it to one
 *    item, no ?id= meant "where item_id = item_id" (every item);
 *  - the Min / Max inputs keep only the barcodes whose number lies in that range;
 *  - the copy/csv/excel/pdf/print buttons are the "Export CSV" toolbar action;
 *  - "In Date"/"In Type"/"In ID" come from tbl_item_barcode.in_type + in_ref_id
 *    (see Support\BarcodeDocuments), the out trio from out_type + out_ref_id and
 *    print "-" while the barcode is still in stock;
 *  - Purity is pweight / gweight formatted with 3 decimals and badged when > 1.000
 *    (the legacy highlight);
 *  - Available = green YES / red NO, Location = fetchlocationcode() or "Unspecified".
 *
 * Added by the Filament port (the legacy page had neither):
 *  - the Location cell is a Select that moves the barcode straight away like a
 *    one-barcode Change Location (tbl_location_change batch + location change audit);
 *  - the In ID / Out ID cells link to the document the barcode came in / went out
 *    with (Metal Transfer has no single-document page, as in the legacy app);
 *  - "Print labels" (row + bulk action) hands the selected ids to the
 *    Barcodes\PrintLabels page, which runs the legacy Zebra Browser Print JS;
 *  - "History" (row action) opens Barcodes\BarcodeHistory: every transaction of the piece;
 *  - the searched words are marked inside the searchable cells (In ID, Barcode,
 *    Description, Remarks), like the classic page's DataTables searchHighlight.
 *
 * Added with the metal types: a Metal column (the item's metal) and a Metal filter (the metals the
 * user's branch trades, Metal::whereItemMetal()), on both UIs.
 */
class BarcodesTable
{
    /** @param  int  $available  tbl_item_barcode.available shown by the page (0 in stock, 1 gone) */
    public static function configure(Table $table, int $available = 0): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy');
        $amountAccuracy = (int) cfg('amount_accuracy');
        $currencyabb = (string) fetchcurrencyabb(1);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch())->where('available', $available))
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
                    ->formatStateUsing(fn ($state, $livewire) => self::highlight($state, $livewire->getTableSearch()))
                    ->url(fn (ItemBarcode $record) => BarcodeDocuments::inUrl($record->in_type, $record->in_ref_id))
                    ->openUrlInNewTab(),
                TextColumn::make('barcode')->label('Barcode')->weight('bold')->sortable()->searchable()
                    ->formatStateUsing(fn ($state, $livewire) => self::highlight($state, $livewire->getTableSearch())),
                TextColumn::make('item_code')
                    ->label('Item Code')
                    ->state(fn (ItemBarcode $record) => fetchitemcode($record->item_id)),
                TextColumn::make('metal')
                    ->label('Metal')
                    ->state(fn (ItemBarcode $record) => Metal::label(Metal::ofItem($record->item_id))),
                TextColumn::make('description')->label('Description')->searchable()->wrap()
                    ->formatStateUsing(fn ($state, $livewire) => self::highlight($state, $livewire->getTableSearch(), 60)),
                TextColumn::make('purity_display')
                    ->label('Purity')
                    ->badge()
                    ->state(fn (ItemBarcode $record) => number_format(self::purity($record), 3))
                    ->color(fn (ItemBarcode $record) => self::purity($record) > 1.000 ? 'warning' : 'gray'),
                TextColumn::make('gweight')->label('G.Weight')->sortable()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>'))->html(),
                TextColumn::make('gweighttag')->label('G.Weight Tag')->sortable()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>'))->html(),
                TextColumn::make('remarks')->label('Remarks')->searchable()->wrap()
                    ->formatStateUsing(fn ($state, $livewire) => self::highlight($state, $livewire->getTableSearch(), 40)),
                TextColumn::make('unitmaking')->label('Unit Making')->sortable()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $amountAccuracy).' <b>'.e($currencyabb).'</b>'))->html(),
                TextColumn::make('pweight')->label('P.Weight')->sortable()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>'))->html(),
                // a one-barcode Change Location, so the move shows in the Location Change History and audit
                SelectColumn::make('location')
                    ->label('Location')
                    ->options(fn () => [0 => 'Unspecified'] + LegacyOptions::locations())
                    ->selectablePlaceholder(false)
                    ->updateStateUsing(function (ItemBarcode $record, $state) {
                        ChangeLocation::changeLocation([(int) $record->id], (int) $state);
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
                // the metal of the barcode's item (only the metals the user's branch trades)
                SelectFilter::make('metal')
                    ->label('Metal')
                    ->options(fn () => Metal::options(Legacy::sessionBranch()))
                    ->visible(fn () => count(Metal::options(Legacy::sessionBranch())) > 1)
                    ->query(function (Builder $query, array $data) {
                        if (is_numeric($data['value'] ?? null)) {
                            Metal::whereItemMetal($query->getQuery(), (int) $data['value']);
                        }
                    }),
                // legacy Min / Max inputs: barcode number within the range (either end optional)
                Filter::make('barcode_range')
                    ->schema([
                        TextInput::make('min')->label('Min barcode')->numeric(),
                        TextInput::make('max')->label('Max barcode')->numeric(),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when(is_numeric($data['min'] ?? null), fn (Builder $q) => $q->whereRaw('CAST(barcode AS DECIMAL(30, 4)) >= ?', [(int) $data['min']]))
                        ->when(is_numeric($data['max'] ?? null), fn (Builder $q) => $q->whereRaw('CAST(barcode AS DECIMAL(30, 4)) <= ?', [(int) $data['max']])))
                    ->indicateUsing(fn (array $data) => array_filter([
                        is_numeric($data['min'] ?? null) ? 'Barcode ≥ '.(int) $data['min'] : null,
                        is_numeric($data['max'] ?? null) ? 'Barcode ≤ '.(int) $data['max'] : null,
                    ])),
                SelectFilter::make('branch')
                    ->label('Branch')
                    ->options(fn () => Legacy::visibleBranches()->pluck('name', 'id')->all())
                    ->visible(fn () => Legacy::branch() === 0),
                SelectFilter::make('location')
                    ->label('Location')
                    ->options(fn () => [0 => 'Unspecified'] + LegacyOptions::locations()),
            ])
            ->recordActions([
                Action::make('history')
                    ->label('History')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('info')
                    ->url(fn (ItemBarcode $record) => BarcodeHistory::getUrl(['barcode' => (string) $record->barcode]))
                    ->openUrlInNewTab(),
                Action::make('printLabel')
                    ->label('Print label')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('warning')
                    ->url(fn (ItemBarcode $record) => PrintLabels::getUrl(['ids' => (string) $record->id]))
                    ->openUrlInNewTab(),
            ])
            ->headerActions([
                Action::make('exportCsv')
                    ->label('Export CSV')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->action(fn ($livewire) => self::exportCsv($livewire->getFilteredSortedTableQuery()->get(), $available)),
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

    /** The legacy export buttons (columns 1-17 of the DataTable) for the filtered rows. */
    public static function exportCsv(Collection $records, int $available): StreamedResponse
    {
        $weightAccuracy = (int) cfg('weight_accuracy');
        $amountAccuracy = (int) cfg('amount_accuracy');
        $locations = DB::table('tbl_location')->pluck('code', 'id');
        $filename = ($available === 1 ? 'unavailable' : 'available').'-barcodes-'.date('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($records, $weightAccuracy, $amountAccuracy, $locations) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['In Date', 'In Type', 'In ID', 'Barcode', 'Item Code', 'Metal', 'Purity', 'G.Weight', 'G.Weight Tag', 'Unit Making', 'P.Weight', 'Remarks', 'Location', 'Branch', 'Available', 'Out Date', 'Out Type', 'Out ID']);
            foreach ($records as $record) {
                $gone = (int) $record->out_type !== 0;
                fputcsv($out, [
                    self::fmtDate(BarcodeDocuments::inDate($record->in_type, $record->in_ref_id)),
                    BarcodeDocuments::inLabel($record->in_type),
                    $record->in_ref_id,
                    $record->barcode,
                    fetchitemcode($record->item_id),
                    Metal::label(Metal::ofItem($record->item_id)),
                    number_format(self::purity($record), 3),
                    number_format((float) $record->gweight, $weightAccuracy),
                    number_format((float) $record->gweighttag, $weightAccuracy),
                    number_format((float) $record->unitmaking, $amountAccuracy),
                    number_format((float) $record->pweight, $weightAccuracy),
                    $record->remarks,
                    (int) $record->location !== 0 ? ($locations[(int) $record->location] ?? '') : 'Unspecified',
                    fetchbranchname($record->branch),
                    (int) $record->available === 0 ? 'YES' : 'NO',
                    $gone ? self::fmtDate(BarcodeDocuments::outDate($record->out_type, $record->out_ref_id)) : '-',
                    BarcodeDocuments::outLabel($record->out_type),
                    $gone ? $record->out_ref_id : '-',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /** Legacy: pweight / gweight with the division-by-zero guard. */
    public static function purity(ItemBarcode $record): float
    {
        return ((float) $record->gweight > 0) ? ((float) $record->pweight / (float) $record->gweight) : 0.0;
    }

    /**
     * $value escaped, with every word of the table search (Filament splits it on spaces and
     * LIKE-matches each word) wrapped in <mark>. $limit cuts the text like ->limit(), which
     * Filament skips for HTML states, but a cell holding a match is shown in full.
     */
    public static function highlight(mixed $value, ?string $search, ?int $limit = null): HtmlString
    {
        $text = (string) $value;
        $terms = preg_split('/\s+/u', trim((string) $search), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        usort($terms, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a)); // longest first
        $pattern = '/('.implode('|', array_map(fn (string $term) => preg_quote($term, '/'), $terms)).')/iu';

        if (! $terms || preg_match($pattern, $text) !== 1) {
            return new HtmlString(e($limit !== null ? Str::limit($text, $limit) : $text));
        }

        // odd parts are the captured matches
        $html = '';
        foreach (preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
            $html .= $i % 2 ? '<mark class="ej-search-hit">'.e($part).'</mark>' : e($part);
        }

        return new HtmlString($html);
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
