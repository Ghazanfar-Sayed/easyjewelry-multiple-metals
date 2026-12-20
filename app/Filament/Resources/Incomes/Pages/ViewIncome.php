<?php

namespace App\Filament\Resources\Incomes\Pages;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\IncomeAudits\IncomeAuditResource;
use App\Filament\Resources\Incomes\IncomeResource;
use App\Filament\Resources\Invoices\Widgets\PartyBalance;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\TransactionMath;
use App\Models\IncomeMain;
use App\Support\AccountCodes;
use App\Support\IncomeDocument;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\MoneyVoucher;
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
use Illuminate\Support\HtmlString;

/**
 * Read-only "View Income" (the panel twin of the Classic /viewincome): the header, the lines with their
 * VAT code, VAT and total, the stored totals, and Print (the Tax Invoice / Tax Credit Note sheet).
 */
class ViewIncome extends ViewRecord
{
    protected static string $resource = IncomeResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewincome', 'viewincomes']);
    }

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        abort_unless(static::canAccess(), 403);
        // validatepermission(): a branch user sees the documents of their own branch only
        abort_if(ExpenseResource::branchForbidden($this->getRecord()->branch), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return IncomeDocument::title($this->getRecord()).' '.IncomeDocument::number((int) $this->getRecord()->getKey());
    }

    /** The party's balance above the document (the widget of ShowsPartyBalance, for the stored party). */
    protected function getHeaderWidgets(): array
    {
        return [PartyBalance::class];
    }

    /** @return array<string, mixed> */
    public function getWidgetData(): array
    {
        return ['party' => (int) $this->getRecord()->party ?: null, 'role' => 'party'];
    }

    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();

        return [
            DocumentViewActions::print(route('admin.print.income', ['id' => $record->getKey()]))
                ->visible(fn () => MoneyVoucher::canPrint('income.print', $record->creator)),
            EditAction::make()->color('warning'),
            Action::make('log')
                ->label('Audit Log')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => IncomeAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    /** The document's lines: Account / Description / Amount / VAT code / VAT / Total. */
    public function lines(): array
    {
        $record = $this->getRecord();
        $lines = IncomeDocument::lines((int) $record->getKey());
        $accounts = DB::table('tbl_account')->whereIn('id', $lines->pluck('account'))->get()->keyBy('id');
        $codes = IncomeDocument::vatCodes();

        return $lines->map(fn (object $line) => [
            'account' => isset($accounts[(int) $line->account])
                ? accounttypename($accounts[(int) $line->account]->type).' > '.AccountCodes::label($accounts[(int) $line->account]->code ?? null, $accounts[(int) $line->account]->name)
                : '-',
            'memo' => (string) $line->memo,
            'amount' => DocumentViewActions::money($line->subtotal, $record->currency),
            'vat_code' => $codes[(string) $line->vat_code]['label'] ?? (string) $line->vat_code,
            'vat' => DocumentViewActions::money($line->vat, $record->currency),
            'total' => DocumentViewActions::money($line->total, $record->currency),
        ])->all();
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Income Debit / Credit')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->components([
                        TextEntry::make('id')->label('No.')->weight('bold')
                            ->formatStateUsing(fn ($state) => IncomeDocument::number((int) $state)),

                        TextEntry::make('direction')->label('Direction')->badge()
                            ->formatStateUsing(fn ($state) => IncomeDocument::label($state))
                            ->color(fn ($state) => IncomeDocument::isCredit($state) ? 'danger' : 'success'),

                        TextEntry::make('date')->label('Date')
                            ->state(fn (IncomeMain $record) => DocumentViewActions::date($record->date)),

                        TextEntry::make('party')->label('Party')
                            ->state(fn (IncomeMain $record) => fetchpartyname($record->party)),

                        TextEntry::make('currency')->label('Currency')
                            ->state(fn (IncomeMain $record) => fetchcurrencyabb($record->currency)),

                        TextEntry::make('reference')->label('Reference')->placeholder('-'),

                        TextEntry::make('memo')->label('Memo')->placeholder('-')->columnSpan(2),
                    ]),

                Section::make('Lines')
                    ->components([
                        RepeatableEntry::make('lines')
                            ->hiddenLabel()
                            ->state(fn () => $this->lines())
                            ->placeholder('No lines.')
                            ->table([
                                TableColumn::make('Account')->width('30%'),
                                TableColumn::make('Description')->width('20%'),
                                TableColumn::make('Amount')->alignment(Alignment::End),
                                TableColumn::make('VAT code'),
                                TableColumn::make('VAT')->alignment(Alignment::End),
                                TableColumn::make('Total')->alignment(Alignment::End),
                            ])
                            ->schema([
                                TextEntry::make('account')->hiddenLabel(),
                                TextEntry::make('memo')->hiddenLabel()->placeholder('-'),
                                TextEntry::make('amount')->hiddenLabel()->alignEnd(),
                                TextEntry::make('vat_code')->hiddenLabel(),
                                TextEntry::make('vat')->hiddenLabel()->alignEnd(),
                                TextEntry::make('total')->hiddenLabel()->alignEnd(),
                            ]),
                    ]),

                Section::make('Totals')
                    ->columns(['md' => 3])
                    ->components([
                        TextEntry::make('subtotal')->label('Subtotal')->weight('bold')
                            ->state(fn (IncomeMain $record) => DocumentViewActions::money($record->subtotal, $record->currency)),
                        TextEntry::make('vat')->label('VAT')->weight('bold')
                            ->state(fn (IncomeMain $record) => DocumentViewActions::money($record->vat, $record->currency)),
                        TextEntry::make('total')->label('Total')->weight('bold')
                            ->state(fn (IncomeMain $record) => DocumentViewActions::money($record->total, $record->currency)),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->collapsed()
                    ->components([
                        TextEntry::make('exchangerate')->label('Exchange Rate')
                            ->state(fn (IncomeMain $record) => number_format((float) $record->exchangerate, TransactionMath::exchangeRateAccuracy())),
                        TextEntry::make('branch')->label('Branch')
                            ->state(fn (IncomeMain $record) => fetchbranchname($record->branch)),
                        TextEntry::make('creator')->label('Creator')->html()
                            ->state(fn (IncomeMain $record) => new HtmlString(
                                '<b>'.e((string) fetchusername($record->creator)).'</b>'
                                .(($created = LegacyList::fmtDate($record->created_at, 'd/m/Y h:i A')) !== '' ? '<br>'.$created : '')
                            )),
                        TextEntry::make('editor')->label('Editor')->html()
                            ->state(fn (IncomeMain $record) => (int) ($record->editor ?? 0) !== 0
                                ? new HtmlString('<b>'.e((string) fetchusername($record->editor)).'</b><br>'.LegacyList::fmtDate($record->edited_at, 'd/m/Y h:i A'))
                                : '-'),
                    ]),
            ]);
    }
}
