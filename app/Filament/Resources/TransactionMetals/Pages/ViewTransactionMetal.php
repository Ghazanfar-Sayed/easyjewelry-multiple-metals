<?php

namespace App\Filament\Resources\TransactionMetals\Pages;

use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\TransactionMetals\Actions\TransactionMetalActions;
use App\Filament\Resources\TransactionMetals\Schemas\TransactionMetalForm;
use App\Filament\Resources\TransactionMetals\Tables\TransactionMetalsTable;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Filament\Support\TransactionMath;
use App\Models\TransactionMetalMain;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\MetalTransactionKind;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

/**
 * Read-only "View Transaction" (legacy viewtransactionm.php, ViewtransactionmController).
 *
 * Header figures of the legacy card: transaction number / ref, Rate (Ounce) in $, Rate (g) in the
 * base currency, Exchange Rate ($/AED), date, party, to party, Pay/Receive type and memo (a P2P shows
 * its kind and From Party -> To Party instead of the type, App\Support\MetalTransactionKind); the item
 * table below lists every tbl_transaction_metal line (item code, actual purity, quantity, gross and
 * pure weight) with the sums the list page (viewtransactionsm.php) showed.
 */
class ViewTransactionMetal extends ViewRecord
{
    protected static string $resource = TransactionMetalResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewtransactionm', 'viewtransactionsm']);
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
        return 'View Transaction #'.$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return DocumentViewActions::branchName($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();

        return [
            // The legacy list only offered the voucher when the transaction has no "to party".
            // Panel print sheet for voucherm.php (routes/filament-print.php); the classic
            // /voucherm?id= page is untouched and still reachable.
            DocumentViewActions::print(url('/admin/print/voucher-metal/'.$record->getKey()))
                ->visible((int) $record->to_party === 0),
            TransactionMetalActions::edit(),
            DocumentViewActions::attachments(6, $record->getKey(), url('/viewtransactionsm')),
            \Filament\Actions\Action::make('log')
                ->label('Audit Log')
                ->icon(\Filament\Support\Icons\Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => \App\Filament\Resources\TransactionMetalAudits\TransactionMetalAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    /** tbl_transaction_metal lines of this transaction. */
    public function lines(): array
    {
        $weightAccuracy = TransactionMath::weightAccuracy();
        $items = TransactionMath::nonBarcodeItemOptions();

        return DB::table('tbl_transaction_metal')
            ->where('transaction_metal_id', $this->getRecord()->getKey())
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => [
                'item' => $items[$row->item_id] ?? ('*'.(DB::table('tbl_item')->where('id', $row->item_id)->value('item_code') ?? $row->item_id).'*'),
                'purity' => number_format((float) $row->purity, $weightAccuracy),
                'quantity' => (int) $row->quantity,
                'gweight' => DocumentViewActions::weight($row->gweight),
                'pweight' => DocumentViewActions::weight($row->pweight),
            ])
            ->all();
    }

    private static function isP2p(TransactionMetalMain $record): bool
    {
        return MetalTransactionKind::of($record) === MetalTransactionKind::P2P;
    }

    public function infolist(Schema $schema): Schema
    {
        $totals = fn () => TransactionMetalsTable::detail($this->getRecord());

        return $schema
            ->columns(1)
            ->components([
                Section::make('Transaction')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        TextEntry::make('id')->label('Transaction #')->weight('bold'),

                        TextEntry::make('transactionrefnumber')->label('Transaction Ref')->placeholder('-'),

                        TextEntry::make('kind')->label('Kind')->badge()
                            ->state(fn (TransactionMetalMain $record) => MetalTransactionKind::OPTIONS[MetalTransactionKind::of($record)])
                            ->color(fn (TransactionMetalMain $record) => self::isP2p($record) ? 'info' : 'gray'),

                        TextEntry::make('type')->label('Type')->badge()
                            ->formatStateUsing(fn ($state) => TransactionMetalForm::TYPES[(int) $state] ?? '')
                            ->color(fn ($state) => (int) $state === 1 ? 'danger' : 'success')
                            ->visible(fn (TransactionMetalMain $record) => ! self::isP2p($record)),

                        TextEntry::make('date')->label('Date')
                            ->state(fn (TransactionMetalMain $record) => DocumentViewActions::date($record->date)),

                        TextEntry::make('metalozrate')->label('Rate (Ounce)')
                            ->state(fn (TransactionMetalMain $record) => number_format((float) $record->metalozrate, TransactionMath::exchangeRateAccuracy()).' $'),

                        TextEntry::make('metalgrate')->label('Rate (g)')
                            ->state(fn (TransactionMetalMain $record) => number_format((float) $record->metalgrate, TransactionMath::exchangeRateAccuracy()).' '.fetchcurrencyabb(1)),

                        TextEntry::make('metalexchangerate')->label('Exchange Rate')
                            ->state(fn (TransactionMetalMain $record) => number_format((float) $record->metalexchangerate, TransactionMath::exchangeRateAccuracy()).' $/AED'),

                        TextEntry::make('party')
                            ->label(fn (TransactionMetalMain $record) => self::isP2p($record) ? 'From Party' : 'Party')
                            ->state(fn (TransactionMetalMain $record) => fetchpartyname(MetalTransactionKind::partiesOf($record)[0])),

                        TextEntry::make('to_party')->label('To Party')
                            ->state(fn (TransactionMetalMain $record) => fetchpartyname(MetalTransactionKind::partiesOf($record)[1]))
                            ->visible(fn (TransactionMetalMain $record) => self::isP2p($record)),

                        TextEntry::make('memo')->label('Memo')->placeholder('-')->columnSpanFull(),
                    ]),

                Section::make('Items')
                    ->components([
                        RepeatableEntry::make('lines')
                            ->hiddenLabel()
                            ->state(fn () => $this->lines())
                            ->placeholder('No items.')
                            ->table([
                                TableColumn::make('Item'),
                                TableColumn::make('Actual Purity')->alignment(Alignment::End),
                                TableColumn::make('Quantity')->alignment(Alignment::End),
                                TableColumn::make('Gross Weight')->alignment(Alignment::End),
                                TableColumn::make('Pure Weight')->alignment(Alignment::End),
                            ])
                            ->schema([
                                TextEntry::make('item')->hiddenLabel(),
                                TextEntry::make('purity')->hiddenLabel()->alignEnd(),
                                TextEntry::make('quantity')->hiddenLabel()->alignEnd(),
                                TextEntry::make('gweight')->hiddenLabel()->alignEnd(),
                                TextEntry::make('pweight')->hiddenLabel()->alignEnd(),
                            ]),
                    ]),

                Section::make('Totals')
                    ->columns(['md' => 3])
                    ->components([
                        TextEntry::make('total_quantity')->label('Quantity')->weight('bold')
                            ->state(fn () => (int) ($totals()->tqty ?? 0).' Pc(s)'),
                        TextEntry::make('total_gweight')->label('G.Weight')->weight('bold')
                            ->state(fn () => DocumentViewActions::weight($totals()->tgweight ?? 0)),
                        TextEntry::make('total_pweight')->label('P.Weight')->weight('bold')
                            ->state(fn () => DocumentViewActions::weight($totals()->tpweight ?? 0)),
                    ]),
            ]);
    }
}
