<?php

namespace App\Filament\Resources\ExchangeMetals\Pages;

use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\ExchangeMetals\Tables\ExchangeMetalsTable;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\ExchangeMath;
use App\Models\ExchangeMetal;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

/**
 * Read-only "View Exchange Metal" (legacy viewexchangemetal.php, ViewexchangemetalController).
 *
 * The legacy page was one item table with a "Type" column (1 = From / out of stock,
 * 2 = To / into stock). It is split here into the two tables the figures belong to, with the same
 * columns (Item, Description, Purity, Quantity, Gross Weight, Pure Weight, Unit Making,
 * Total Making) and the same item labels the legacy select produced: the barcode for an outgoing
 * barcode line, ".CODE." for a barcodeable item taken in, "*CODE*" for a non-barcode item.
 * The barcodes created by the "To" lines (modals/modalentersubdetails.php, tbl_item_barcode with
 * in_type = 3) are listed underneath, and the totals are the exchangemetal.php totalcalc() sums plus
 * the list page's "Pure in/out difference".
 */
class ViewExchangeMetal extends ViewRecord
{
    protected static string $resource = ExchangeMetalResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewexchangemetal', 'viewexchangesem']);
    }

    /** validatepermission($sessionbranch, $branch) of the legacy page. */
    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        abort_unless(static::canAccess(), 403);

        validatepermission(Legacy::sessionBranch(), $this->getRecord()->branch);
    }

    public function getTitle(): string|Htmlable
    {
        return 'View Exchange Metal #'.$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return DocumentViewActions::branchName($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();
        $locked = ExchangeMetalsTable::locked($record);
        $tip = $locked ? 'Exchanged items have been sold, put on layaway or listed on Shopify' : null;

        return [
            EditAction::make()->color('warning')->disabled($locked)->tooltip($tip),
            Action::make('barcodes')
                ->label('Barcode items')
                ->icon(Heroicon::OutlinedQrCode)
                ->color('gray')
                ->url(\App\Filament\Pages\Barcodes\PrintBatch::getUrl(['type' => ExchangeMath::EXCHANGE_IN_TYPE, 'id' => $record->getKey()]), shouldOpenInNewTab: true),
            Action::make('log')
                ->label('Audit Log')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => \App\Filament\Resources\ExchangeMetalAudits\ExchangeMetalAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    /** @var array<int|string, mixed>|null cached details() result for this page instance */
    protected ?array $detailCache = null;

    /** tbl_exchange_metal_details rows of this exchange, keyed by the legacy line type. */
    protected function details(): array
    {
        if ($this->detailCache !== null) {
            return $this->detailCache;
        }

        $weightAccuracy = ExchangeMath::weightAccuracy();
        $lines = [ExchangeMath::TYPE_OUT => [], ExchangeMath::TYPE_IN => [], 'raw' => []];

        $rows = DB::table('tbl_exchange_metal_details')
            ->where('exchange_metal_id', $this->getRecord()->getKey())
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            $barcodeable = (int) DB::table('tbl_item')->where('id', $row->item_id)->value('barcodeable');
            $code = (string) DB::table('tbl_item')->where('id', $row->item_id)->value('item_code');

            if ($barcodeable === 1 && (int) $row->type === ExchangeMath::TYPE_OUT) {
                $item = (string) DB::table('tbl_item_barcode')->where('id', $row->item_details_id)->value('barcode');
            } elseif ($barcodeable === 1) {
                $item = '.'.$code.'.';
            } else {
                $item = '*'.$code.'*';
            }

            $line = [
                'item' => $item,
                'description' => (string) $row->description,
                'purity' => number_format((float) $row->purity, $weightAccuracy),
                'quantity' => (int) $row->quantity,
                'gweight' => DocumentViewActions::weight($row->gweight),
                'pweight' => DocumentViewActions::weight($row->pweight),
                'unitmaking' => DocumentViewActions::money($row->unitmaking),
                'totalmaking' => DocumentViewActions::money($row->totalmaking),
            ];

            if (isset($lines[(int) $row->type])) {
                $lines[(int) $row->type][] = $line;
            }

            $lines['raw'][] = [
                'type' => (int) $row->type,
                'gweight' => (float) $row->gweight,
                'pweight' => (float) $row->pweight,
                'totalmaking' => (float) $row->totalmaking,
            ];
        }

        return $this->detailCache = $lines;
    }

    public function outLines(): array
    {
        return $this->details()[ExchangeMath::TYPE_OUT];
    }

    public function inLines(): array
    {
        return $this->details()[ExchangeMath::TYPE_IN];
    }

    /** Barcodes the "To" lines created (tbl_item_barcode, in_type 3). */
    public function inBarcodes(): array
    {
        $weightAccuracy = ExchangeMath::weightAccuracy();

        return DB::table('tbl_item_barcode as b')
            ->leftJoin('tbl_location as l', 'l.id', '=', 'b.location')
            ->where('b.in_type', ExchangeMath::EXCHANGE_IN_TYPE)
            ->where('b.in_ref_id', $this->getRecord()->getKey())
            ->orderBy('b.id')
            ->get(['b.barcode', 'b.description', 'b.purity', 'b.gweight', 'b.gweighttag', 'b.pweight', 'b.remarks', 'b.location', 'l.code'])
            ->map(fn ($row) => [
                'barcode' => (string) $row->barcode,
                'description' => (string) $row->description,
                'purity' => number_format((float) $row->purity, $weightAccuracy),
                'gweight' => DocumentViewActions::weight($row->gweight),
                'gweighttag' => DocumentViewActions::weight($row->gweighttag),
                'pweight' => DocumentViewActions::weight($row->pweight),
                'remarks' => (string) $row->remarks,
                'location' => (int) $row->location !== 0 ? (string) $row->code : '-',
            ])
            ->all();
    }

    public function infolist(Schema $schema): Schema
    {
        $totals = fn () => ExchangeMath::exchangeTotals($this->details()['raw']);
        $weightAccuracy = ExchangeMath::weightAccuracy();

        return $schema
            ->columns(1)
            ->components([
                Section::make('Exchange Metal')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        TextEntry::make('id')->label('Exchange #')->weight('bold'),

                        TextEntry::make('date')->label('Date')
                            ->state(fn (ExchangeMetal $record) => DocumentViewActions::date($record->date)),

                        // Stored by the legacy "set party" modal (ajaxsetpartymetalexchange).
                        TextEntry::make('party')->label('Party')->placeholder('-')
                            ->state(fn (ExchangeMetal $record) => (int) ($record->party ?? 0) !== 0 ? fetchpartyname($record->party) : null),

                        TextEntry::make('barcoding_status')->label('Barcoding Status')->badge()
                            ->state(fn (ExchangeMetal $record) => str_contains(checkbarcodingstatusbyinid(ExchangeMath::EXCHANGE_IN_TYPE, $record->id), 'In-complete') ? 'In-complete' : 'Complete')
                            ->color(fn ($state) => $state === 'Complete' ? 'success' : 'danger'),

                        TextEntry::make('memo')->label('Memo')->placeholder('-')->columnSpanFull(),
                    ]),

                Section::make('Items out (From)')
                    ->description('Barcodes and stock this exchange gave away (line type 1).')
                    ->components([
                        $this->lineTable('out_lines', fn () => $this->outLines()),
                    ]),

                Section::make('Items in (To)')
                    ->description('Items this exchange took into stock (line type 2).')
                    ->components([
                        $this->lineTable('in_lines', fn () => $this->inLines()),
                    ]),

                Section::make('Barcodes created')
                    ->components([
                        RepeatableEntry::make('in_barcodes')
                            ->hiddenLabel()
                            ->state(fn () => $this->inBarcodes())
                            ->placeholder('No barcodes.')
                            ->table([
                                TableColumn::make('Barcode'),
                                TableColumn::make('Description'),
                                TableColumn::make('Purity')->alignment(Alignment::End),
                                TableColumn::make('G.Weight')->alignment(Alignment::End),
                                TableColumn::make('G.Weight Tag')->alignment(Alignment::End),
                                TableColumn::make('P.Weight')->alignment(Alignment::End),
                                TableColumn::make('Remarks'),
                                TableColumn::make('Location'),
                            ])
                            ->schema([
                                TextEntry::make('barcode')->hiddenLabel()->weight('bold'),
                                TextEntry::make('description')->hiddenLabel(),
                                TextEntry::make('purity')->hiddenLabel()->alignEnd(),
                                TextEntry::make('gweight')->hiddenLabel()->alignEnd(),
                                TextEntry::make('gweighttag')->hiddenLabel()->alignEnd(),
                                TextEntry::make('pweight')->hiddenLabel()->alignEnd(),
                                TextEntry::make('remarks')->hiddenLabel()->placeholder('-'),
                                TextEntry::make('location')->hiddenLabel(),
                            ]),
                    ]),

                Section::make('Totals')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->components([
                        TextEntry::make('total_making_in')->label('Total Making In')->weight('bold')->color('success')
                            ->state(fn () => DocumentViewActions::money($totals()[ExchangeMath::TYPE_IN]['making'])),
                        TextEntry::make('total_gweight_in')->label('Total Gross Weight In')->weight('bold')->color('success')
                            ->state(fn () => DocumentViewActions::weight($totals()[ExchangeMath::TYPE_IN]['gweight'])),
                        TextEntry::make('total_pweight_in')->label('Total Pure Weight In')->weight('bold')->color('success')
                            ->state(fn () => DocumentViewActions::weight($totals()[ExchangeMath::TYPE_IN]['pweight'])),
                        TextEntry::make('total_making_out')->label('Total Making Out')->weight('bold')->color('danger')
                            ->state(fn () => DocumentViewActions::money($totals()[ExchangeMath::TYPE_OUT]['making'])),
                        TextEntry::make('total_gweight_out')->label('Total Gross Weight Out')->weight('bold')->color('danger')
                            ->state(fn () => DocumentViewActions::weight($totals()[ExchangeMath::TYPE_OUT]['gweight'])),
                        TextEntry::make('total_pweight_out')->label('Total Pure Weight Out')->weight('bold')->color('danger')
                            ->state(fn () => DocumentViewActions::weight($totals()[ExchangeMath::TYPE_OUT]['pweight'])),

                        // viewexchangesem.php: in P.Weight - out P.Weight, red when negative,
                        // blue with a leading "+" when positive, grey when zero.
                        TextEntry::make('pure_diff')->label('Pure in/out difference')->badge()->size('lg')
                            ->state(function () use ($totals, $weightAccuracy) {
                                $t = $totals();
                                $diff = $t[ExchangeMath::TYPE_IN]['pweight'] - $t[ExchangeMath::TYPE_OUT]['pweight'];

                                return ($diff > 0 ? '+' : '').number_format($diff, $weightAccuracy).' g';
                            })
                            ->color(function () use ($totals) {
                                $t = $totals();
                                $diff = $t[ExchangeMath::TYPE_IN]['pweight'] - $t[ExchangeMath::TYPE_OUT]['pweight'];

                                return $diff < 0 ? 'danger' : ($diff > 0 ? 'info' : 'gray');
                            })
                            ->columnSpanFull(),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->collapsed()
                    ->components([
                        TextEntry::make('creator')->label('Creator')
                            ->state(fn (ExchangeMetal $record) => fetchusername($record->creator)),
                        TextEntry::make('branch')->label('Branch')
                            ->state(fn (ExchangeMetal $record) => fetchbranchname($record->branch)),
                        TextEntry::make('created_at')->label('Created')
                            ->state(fn (ExchangeMetal $record) => LegacyList::fmtDate($record->created_at, 'd/M/Y h:i A') ?: '-'),
                        TextEntry::make('edited_at')->label('Edited')
                            ->state(fn (ExchangeMetal $record) => LegacyList::fmtDate($record->edited_at, 'd/M/Y h:i A') ?: '-'),
                    ]),
            ]);
    }

    /** The legacy item table columns (without the Type column, which is the section heading here). */
    protected function lineTable(string $name, \Closure $state): RepeatableEntry
    {
        return RepeatableEntry::make($name)
            ->hiddenLabel()
            ->state($state)
            ->placeholder('No items.')
            ->table([
                TableColumn::make('Item'),
                TableColumn::make('Description'),
                TableColumn::make('Purity')->alignment(Alignment::End),
                TableColumn::make('Quantity')->alignment(Alignment::End),
                TableColumn::make('Gross Weight')->alignment(Alignment::End),
                TableColumn::make('Pure Weight')->alignment(Alignment::End),
                TableColumn::make('Unit Making')->alignment(Alignment::End),
                TableColumn::make('Total Making')->alignment(Alignment::End),
            ])
            ->schema([
                TextEntry::make('item')->hiddenLabel()->weight('bold'),
                TextEntry::make('description')->hiddenLabel(),
                TextEntry::make('purity')->hiddenLabel()->alignEnd(),
                TextEntry::make('quantity')->hiddenLabel()->alignEnd(),
                TextEntry::make('gweight')->hiddenLabel()->alignEnd(),
                TextEntry::make('pweight')->hiddenLabel()->alignEnd(),
                TextEntry::make('unitmaking')->hiddenLabel()->alignEnd(),
                TextEntry::make('totalmaking')->hiddenLabel()->alignEnd(),
            ]);
    }
}
