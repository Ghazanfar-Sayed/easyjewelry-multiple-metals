<?php

namespace App\Filament\Resources\Expenses\Pages;

use App\Filament\Resources\ChequeAudits\ChequeAuditResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Expenses\Tables\ExpensesTable;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\EInvoiceActions;
use App\Filament\Support\TransactionMath;
use App\Models\ExpenseMain;
use App\Support\ChequePayment;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PostDatedCheque;
use App\Support\PostedDocument;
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
 * Read-only "View Cheque" (legacy viewexpense.php, ViewexpenseController).
 *
 * Figures of the legacy card: cheque number, taxation (Tax / Tax-Free), date, currency, paid from (an account or a party),
 * memo, the tbl_expense line table (Account / Memo / Amount) and the stored subtotal, VAT and total.
 * The legacy page never set a branch, so there is no branch check (as in the classic port).
 */
class ViewExpense extends ViewRecord
{
    protected static string $resource = ExpenseResource::class;

    public const TAXTYPES = [1 => 'Tax', 2 => 'Tax-Free'];

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewexpense', 'viewexpenses']);
    }

    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        abort_unless(static::canAccess(), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'View Cheque #'.$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        // e-invoicing register (B2): the branch and the Draft / Due in N days / OVERDUE / Posted badge
        return EInvoiceActions::subheading('expense', $this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();

        return [
            EInvoiceActions::viewPageAction('expense'), // e-invoicing register (B2): Post a draft (einvoice_post)
            // the printable voucher (App\Support\MoneyVoucher)
            DocumentViewActions::print(route('admin.print.cheque', ['id' => $record->getKey()])),
            EditAction::make()->color('warning')
                ->visible(! PostedDocument::rowPosted($record)) // e-invoicing register: posted is final
                ->disabled(fn () => ExpensesTable::locked($record))
                ->tooltip(fn () => ExpensesTable::lockedTooltip($record)),
            DocumentViewActions::attachments(2, $record->getKey()),
            Action::make('log')
                ->label('Audit Log')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => ChequeAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    /** An account with its path, or a party (App\Support\ChequePayment). */
    public static function side(mixed $account, mixed $party): HtmlString
    {
        return new HtmlString((int) $account <= 0 && (int) $party > 0
            ? '<b>Party > </b>'.e(trim((string) fetchpartyname((int) $party)))
            : LegacyList::accountPath($account, withCurrency: true, withBranch: true));
    }

    /** tbl_expense lines of this cheque (legacy table: Account / Memo / Amount). */
    public function lines(): array
    {
        $record = $this->getRecord();

        return DB::table('tbl_expense')
            ->where('expense_id', $record->getKey())
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => [
                'account' => self::side($row->bank_account, $row->line_party),
                'memo' => (string) $row->memo,
                'amount' => DocumentViewActions::money($row->subtotal, $record->currency),
            ])
            ->all();
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Cheque')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->components([
                        TextEntry::make('id')->label('Voucher #')->weight('bold'),

                        TextEntry::make('taxtype')->label('Taxation')->badge()
                            ->formatStateUsing(fn ($state) => self::TAXTYPES[(int) $state] ?? '')
                            ->color(fn ($state) => (int) $state === 2 ? 'gray' : 'success'),

                        TextEntry::make('date')->label('Date')
                            ->state(fn (ExpenseMain $record) => DocumentViewActions::date($record->date)),

                        TextEntry::make('currency')->label('Currency')
                            ->state(fn (ExpenseMain $record) => fetchcurrencyabb($record->currency)),

                        TextEntry::make('payment_mode')->label('Payment terms')->badge()
                            ->formatStateUsing(fn ($state) => ChequePayment::label($state))
                            ->color(fn (ExpenseMain $record) => ChequePayment::fromParty($record) ? 'info' : 'success'),

                        TextEntry::make('chequenumber')->label('Cheque number')->placeholder('-')
                            ->visible(fn (ExpenseMain $record) => ChequePayment::isCheque($record->payment_mode)),

                        TextEntry::make('chequedate')->label('Cheque date')->placeholder('-')
                            ->visible(fn (ExpenseMain $record) => ChequePayment::isPdc($record->payment_mode) || filled($record->chequedate))
                            ->state(fn (ExpenseMain $record) => $record->chequedate ? DocumentViewActions::date($record->chequedate) : null)
                            ->helperText(fn (ExpenseMain $record) => PostDatedCheque::isExpense($record) ? 'Post dated: the bank goes down on this date' : null),

                        TextEntry::make('expense_account')->label('Paid from')->html()->columnSpan(2)
                            ->state(fn (ExpenseMain $record) => self::side($record->expense_account, $record->party))
                            ->helperText(fn (ExpenseMain $record) => ChequePayment::fromParty($record) ? 'The party is credited with the total' : null),

                        // only named on it: an account pays
                        TextEntry::make('party')->label('Party on this cheque')
                            ->visible(fn (ExpenseMain $record) => (int) $record->party > 0 && ! ChequePayment::fromParty($record))
                            ->state(fn (ExpenseMain $record) => fetchpartyname($record->party)),

                        TextEntry::make('memo')->label('Memo')->placeholder('-')->columnSpan(2),
                    ]),

                Section::make('Accounts')
                    ->components([
                        RepeatableEntry::make('lines')
                            ->hiddenLabel()
                            ->state(fn () => $this->lines())
                            ->placeholder('No accounts.')
                            ->table([
                                TableColumn::make('Account / party')->width('60%'),
                                TableColumn::make('Memo')->width('20%'),
                                TableColumn::make('Amount')->alignment(Alignment::End),
                            ])
                            ->schema([
                                TextEntry::make('account')->hiddenLabel()->html(),
                                TextEntry::make('memo')->hiddenLabel()->placeholder('-'),
                                TextEntry::make('amount')->hiddenLabel()->alignEnd(),
                            ]),
                    ]),

                Section::make('Totals')
                    ->columns(['md' => 3])
                    ->components([
                        TextEntry::make('subtotal')->label('Subtotal')->weight('bold')
                            ->state(fn (ExpenseMain $record) => DocumentViewActions::money($record->subtotal, $record->currency)),
                        TextEntry::make('vat')->label('VAT')->weight('bold')
                            ->state(fn (ExpenseMain $record) => DocumentViewActions::money($record->vat, $record->currency)),
                        TextEntry::make('total')->label('Total')->weight('bold')
                            ->state(fn (ExpenseMain $record) => DocumentViewActions::money($record->total, $record->currency)),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->collapsed()
                    ->components([
                        // The legacy card kept the exchange rate in a display:none block.
                        TextEntry::make('exchangerate')->label('Exchange Rate')
                            ->state(fn (ExpenseMain $record) => number_format((float) $record->exchangerate, TransactionMath::exchangeRateAccuracy())),
                        TextEntry::make('branch')->label('Branch')
                            ->state(fn (ExpenseMain $record) => fetchbranchname($record->branch)),
                        TextEntry::make('creator')->label('Creator')->html()
                            ->state(fn (ExpenseMain $record) => new HtmlString(
                                '<b>'.e((string) fetchusername($record->creator)).'</b>'
                                .(($created = LegacyList::fmtDate($record->created_at, 'd/m/Y h:i A')) !== '' ? '<br>'.$created : '')
                            )),
                        TextEntry::make('editor')->label('Editor')->html()
                            ->state(fn (ExpenseMain $record) => (int) ($record->editor ?? 0) !== 0
                                ? new HtmlString('<b>'.e((string) fetchusername($record->editor)).'</b><br>'.LegacyList::fmtDate($record->edited_at, 'd/m/Y h:i A'))
                                : '-'),
                    ]),
            ]);
    }
}
