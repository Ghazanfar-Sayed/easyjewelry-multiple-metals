<?php

namespace App\Filament\Resources\BankTransfers\Pages;

use App\Filament\Resources\BankTransferAudits\BankTransferAuditResource;
use App\Filament\Resources\BankTransfers\Actions\BankTransferActions;
use App\Filament\Resources\BankTransfers\BankTransferResource;
use App\Filament\Resources\BankTransfers\Tables\BankTransfersTable;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\TransactionMath;
use App\Models\BankTransfer;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * Read-only "View Transfer" (legacy viewtransferbt.php, ViewtransferbtController).
 *
 * The legacy page had no branch check (validatepermission is commented out there) and showed the
 * transfer number, date, memo, the two banks with their own currency and amount, and the exchange
 * rate. Banks are rendered with the same "Type > [Sub-account > ] Account" path the list uses.
 * The legacy has no attachments for bank transfers; Print is the port-era voucher (App\Support\MoneyVoucher).
 */
class ViewBankTransfer extends ViewRecord
{
    protected static string $resource = BankTransferResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewtransferbt', 'viewtransfersbt']);
    }

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        abort_unless(static::canAccess(), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'View Transfer #'.$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return DocumentViewActions::branchName($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            DocumentViewActions::print(route('admin.print.bank-transfer', ['id' => $this->getRecord()->getKey()])),
            BankTransferActions::edit(),
            Action::make('log')
                ->label('Audit Log')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => BankTransferAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Transfer')
                    ->columns(2)
                    ->components([
                        TextEntry::make('id')->label('Transfer #')->weight('bold'),

                        TextEntry::make('date')->label('Date')
                            ->state(fn (BankTransfer $record) => DocumentViewActions::date($record->date)),

                        TextEntry::make('memo')->label('Memo')->placeholder('-')->columnSpanFull(),

                        TextEntry::make('from_bank_account')->label('From Bank')->html()
                            ->state(fn (BankTransfer $record) => new HtmlString(LegacyList::accountPath($record->from_bank_account, withCurrency: true))),

                        TextEntry::make('amount')->label('Amount')->weight('bold')
                            ->state(fn (BankTransfer $record) => number_format((float) $record->amount, (int) cfg('amount_accuracy'))
                                .' '.BankTransfersTable::accountCurrency($record->from_bank_account)),

                        TextEntry::make('to_bank_account')->label('To Bank')->html()
                            ->state(fn (BankTransfer $record) => new HtmlString(LegacyList::accountPath($record->to_bank_account, withCurrency: true))),

                        TextEntry::make('to_amount')->label('Amount')->weight('bold')
                            ->state(fn (BankTransfer $record) => number_format((float) $record->to_amount, (int) cfg('amount_accuracy'))
                                .' '.BankTransfersTable::accountCurrency($record->to_bank_account)),

                        TextEntry::make('exchangerate')->label('Exchange Rate')
                            ->state(fn (BankTransfer $record) => number_format((float) $record->exchangerate, TransactionMath::exchangeRateAccuracy())),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->collapsed()
                    ->components([
                        TextEntry::make('creator')->label('Creator')
                            ->state(fn (BankTransfer $record) => fetchusername($record->creator)),
                        TextEntry::make('branch')->label('Branch')
                            ->state(fn (BankTransfer $record) => fetchbranchname($record->branch)),
                        TextEntry::make('created_at')->label('Created At')
                            ->state(fn (BankTransfer $record) => LegacyList::fmtDate($record->created_at, 'd/M/Y h:i A') ?: '-'),
                        TextEntry::make('edited_at')->label('Edited At')
                            ->state(fn (BankTransfer $record) => LegacyList::fmtDate($record->edited_at, 'd/M/Y h:i A') ?: '-'),
                    ]),
            ]);
    }
}
