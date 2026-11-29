<?php

namespace App\Filament\Resources\Openings\Pages;

use App\Filament\Pages\Barcodes\PrintBatch;
use App\Filament\Resources\OpeningAudits\OpeningAuditResource;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Openings\Tables\OpeningsTable;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Support\ExchangeMath;
use App\Models\Opening;
use App\Models\Party;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\OpeningPricing;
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
 * Read-only "View Opening" (legacy viewopening.php, ViewopeningController).
 *
 * Same figures as the legacy card: opening number, date, the tbl_opening_details item table
 * (Item, Description, Purity, Quantity, Gross Weight, Pure Weight, Unit Making, Total Making - the
 * item label is the legacy select label, ".CODE." for a barcodeable item and "*CODE*" for a
 * non-barcode item) and the openmetal.php totalcalc() totals of quantity, gross and pure weight.
 * The barcodes the opening created (tbl_item_barcode with in_type = 4, entered through
 * modals/modalentersubdetails.php) are listed underneath.
 *
 * Added with Fix / Unfix (App\Support\OpeningPricing): Type, Hedge, Rate (Ounce) / Rate (g), each line's
 * metal value, what the shareholder is owed and the hedge fixings.
 */
class ViewOpening extends ViewRecord
{
    protected static string $resource = OpeningResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewopening', 'viewopeningsm']);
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
        return 'View Opening #'.$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return DocumentViewActions::branchName($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();
        $locked = OpeningsTable::editLocked($record);
        $tip = OpeningsTable::piecesEditable($record) ? 'Correct the pieces that are still in stock' : OpeningsTable::lockedTip($record);

        return [
            EditAction::make()->color('warning')->disabled($locked)->tooltip($tip),
            // the Fixing Hedge Voucher of the fixings this opening's hedge raised
            DocumentViewActions::hedgeVoucher('opening', (int) $record->getKey()),
            Action::make('barcodes')
                ->label('Barcode items')
                ->icon(Heroicon::OutlinedQrCode)
                ->color('gray')
                ->url(PrintBatch::getUrl(['type' => ExchangeMath::OPENING_IN_TYPE, 'id' => $record->getKey()]), shouldOpenInNewTab: true),
            Action::make('log')
                ->label('Audit Log')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => OpeningAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    /** tbl_opening_details rows with the legacy item label. */
    public function lines(): array
    {
        $weightAccuracy = ExchangeMath::weightAccuracy();

        return DB::table('tbl_opening_details as d')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->where('d.opening_id', $this->getRecord()->getKey())
            ->orderBy('d.id')
            ->get(['d.*', 'i.item_code', 'i.barcodeable'])
            ->map(fn ($row) => [
                'item' => (int) $row->barcodeable === 1 ? '.'.$row->item_code.'.' : '*'.$row->item_code.'*',
                'description' => (string) $row->description,
                'purity' => number_format((float) $row->purity, $weightAccuracy),
                'quantity' => (int) $row->quantity,
                'gweight' => DocumentViewActions::weight($row->gweight),
                'pweight' => DocumentViewActions::weight($row->pweight),
                'unitmaking' => DocumentViewActions::money($row->unitmaking),
                'totalmaking' => DocumentViewActions::money($row->totalmaking),
                'metalvalue' => (float) $row->metalvalue != 0.0 ? DocumentViewActions::money($row->metalvalue) : '—',
            ])
            ->all();
    }

    /** Barcodes created by this opening (tbl_item_barcode, in_type 4). */
    public function barcodes(): array
    {
        $weightAccuracy = ExchangeMath::weightAccuracy();

        return DB::table('tbl_item_barcode as b')
            ->leftJoin('tbl_location as l', 'l.id', '=', 'b.location')
            ->where('b.in_type', ExchangeMath::OPENING_IN_TYPE)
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

    /** openmetal.php totalcalc(): the sums of the displayed lines (identical to the stored totals). */
    public function lineTotals(): object
    {
        return DB::table('tbl_opening_details')
            ->where('opening_id', $this->getRecord()->getKey())
            ->selectRaw('COALESCE(SUM(quantity), 0) AS q, COALESCE(SUM(gweight), 0) AS g, COALESCE(SUM(pweight), 0) AS p, COALESCE(SUM(totalmaking), 0) AS m')
            ->first();
    }

    public function infolist(Schema $schema): Schema
    {
        $totals = fn () => $this->lineTotals();

        return $schema
            ->columns(1)
            ->components([
                Section::make('Open Metal')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        TextEntry::make('id')->label('Opening #')->weight('bold'),

                        TextEntry::make('date')->label('Date')
                            ->state(fn (Opening $record) => DocumentViewActions::date($record->date)),

                        TextEntry::make('from_party')->label('From')
                            ->state(fn (Opening $record) => Party::nameOf($record->from_party)),

                        TextEntry::make('openingtype')->label('Type')->badge()
                            ->state(fn (Opening $record) => OpeningPricing::TYPES[OpeningPricing::type($record->openingtype)])
                            ->color(fn (Opening $record) => OpeningPricing::isFix($record) ? 'success' : 'gray'),

                        TextEntry::make('openinghedgetype')->label('Hedge')
                            ->state(fn (Opening $record) => OpeningPricing::HEDGES[OpeningPricing::hedge($record->openingtype, $record->openinghedgetype)]),

                        TextEntry::make('metalozrate')->label('Rate (Ounce)')
                            ->visible(fn (Opening $record) => OpeningPricing::priced($record->openingtype, $record->openinghedgetype))
                            ->state(fn (Opening $record) => '$ '.number_format((float) $record->metalozrate, (int) cfg('exchange_rate_accuracy', 4))
                                .' · Rate (g) AED '.number_format((float) $record->metalgrate, (int) cfg('exchange_rate_accuracy', 4))),

                        TextEntry::make('hedge_fixings')->label('Hedge fixings')
                            ->visible(fn (Opening $record) => OpeningPricing::isHedged($record))
                            ->state(fn (Opening $record) => DB::table('tbl_fix_metal')->where('opening_id', $record->getKey())->orderBy('id')->get(['id', 'metal_type_id', 'pweight', 'amount'])
                                ->map(fn ($f) => 'Fixing #'.$f->id.' '.Metal::label($f->metal_type_id).' '.DocumentViewActions::weight($f->pweight).' = '.DocumentViewActions::money($f->amount))
                                ->implode(' · ') ?: '—'),

                        TextEntry::make('barcoding_status')->label('Barcoding Status')->badge()
                            ->state(fn (Opening $record) => str_contains(checkbarcodingstatusbyinid(ExchangeMath::OPENING_IN_TYPE, $record->id), 'In-complete') ? 'In-complete' : 'Complete')
                            ->color(fn ($state) => $state === 'Complete' ? 'success' : 'danger'),
                    ]),

                Section::make('Items')
                    ->components([
                        RepeatableEntry::make('lines')
                            ->hiddenLabel()
                            ->state(fn () => $this->lines())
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
                                TableColumn::make('Metal Value')->alignment(Alignment::End),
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
                                TextEntry::make('metalvalue')->hiddenLabel()->alignEnd(),
                            ]),
                    ]),

                Section::make('Barcodes created')
                    ->components([
                        RepeatableEntry::make('barcodes')
                            ->hiddenLabel()
                            ->state(fn () => $this->barcodes())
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
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        TextEntry::make('totalquantity')->label('Total Quantity')->weight('bold')
                            ->state(fn () => (int) $totals()->q.' Pcs'),
                        TextEntry::make('totalgweight')->label('Total Gross Weight')->weight('bold')
                            ->state(fn () => DocumentViewActions::weight($totals()->g)),
                        TextEntry::make('totalpweight')->label('Total Pure Weight')->weight('bold')
                            ->state(fn () => DocumentViewActions::weight($totals()->p)),
                        TextEntry::make('totalmaking')->label('Total Making')->weight('bold')
                            ->state(fn () => DocumentViewActions::money($totals()->m)),
                        TextEntry::make('totalmetalvalue')->label('Metal Value')->weight('bold')
                            ->visible(fn (Opening $record) => OpeningPricing::priced($record->openingtype, $record->openinghedgetype))
                            ->state(fn (Opening $record) => DocumentViewActions::money($record->totalmetalvalue)),
                        TextEntry::make('owed')->label('The shareholder is owed')->weight('bold')
                            ->state(fn (Opening $record) => OpeningPricing::isFix($record)
                                ? DocumentViewActions::money((float) $totals()->m + (float) $record->totalmetalvalue).' (metal value + making, no grams)'
                                : (OpeningPricing::isHedged($record)
                                    ? DocumentViewActions::money((float) $totals()->m + (float) $record->totalmetalvalue).' (making + hedge fixings)'
                                    : DocumentViewActions::money($totals()->m).' making + '.DocumentViewActions::weight($totals()->p).' pure')),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2])
                    ->collapsed()
                    ->components([
                        TextEntry::make('creator')->label('Creator')
                            ->state(fn (Opening $record) => fetchusername($record->creator)),
                        TextEntry::make('branch')->label('Branch')
                            ->state(fn (Opening $record) => fetchbranchname($record->branch)),
                    ]),
            ]);
    }
}
