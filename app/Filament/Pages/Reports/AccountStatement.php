<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Pages\Reports\Support\TableExport;
use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\Support\LegacyList;
use App\Models\Account;
use App\Services\Reports\ReportCell;
use App\Support\AccountCodes;
use App\Support\ChequePayment;
use App\Support\IncomeDocument;
use App\Support\IncomeLedger;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PanelLink;
use App\Support\PostDatedCheque;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Filament replacement for accountstatement.php (AccountstatementController) — the currency
 * ledger of one account.
 *
 * Opened per account (?account=<id>; the legacy ?id= is still accepted), so it carries no
 * sidebar entry — the "Statement" action of the account list / edit page links here.
 *
 * Reproduced exactly: the opening balance from fetchaccountbal($id, null, <day before
 * fromdate>), every ledger row in the legacy order (cheques out/in, currency transactions,
 * bank transfers, loans given and repaid, journals) and the closing balance of the <tfoot>
 * (fetchaccountbal($id, $fromdate, $todate)).
 *
 * Changed from the legacy page (2026-12-12): the legacy put money coming INTO the account in
 * Credit and money going out in Debit (previous + credit - debit), the opposite of the General
 * Ledger and of the opening row. Each row now sits on its accounting side, as in the General
 * Ledger: a receipt into a bank is a Debit, a payment out of it a Credit, and the running balance
 * is previous + debit - credit. The balances themselves are unchanged.
 */
class AccountStatement extends Page implements HasTable
{
    use ExportsReport;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = 'Accountant';

    protected static ?string $title = 'Account Statement';

    protected static ?string $slug = 'reports/account-statement';

    /** Opened per account from the account list / edit page, never from the sidebar. */
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.table-page';

    /** ?account= (legacy ?id=) */
    public ?int $account = null;

    public ?string $initialFrom = null;

    public ?string $initialTo = null;

    /** @var array<string, mixed>|null */
    protected ?array $statement = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('accountstatement');
    }

    public function mount(): void
    {
        $this->account = (int) (request()->query('account') ?? request()->query('id') ?? 0);

        $row = DB::table('tbl_account')->where('id', $this->account)->first();
        abort_unless((bool) $row, 404);

        // legacy validatepermission($sessionbranch, $rowaccount->branch)
        validatepermission(Legacy::sessionBranch(), $row->branch);

        // a Shareholders account has no entries of its own: its detail is the partners on the Balance Sheet
        if ((int) $row->type === Account::SHAREHOLDERS) {
            $this->redirect(BalanceSheet::getUrl());

            return;
        }

        $this->initialFrom = todbdate(request()->query('fromdate'), null);
        $this->initialTo = todbdate(request()->query('todate'), null);
    }

    // ---------------------------------------------------------------- page chrome

    public function getSubheading(): string|Htmlable|null
    {
        $data = $this->data();

        return new HtmlString('<b>'.e($data['branchname']).'</b> : '.e($data['accountname']).' ('.e($data['currencyabb']).')');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('success')
                ->url(fn (): string => $this->printUrl(), shouldOpenInNewTab: true),
            $this->exportAction(),
            Action::make('account')
                ->label('Account')
                ->icon(Heroicon::OutlinedBuildingLibrary)
                ->color('gray')
                ->url(fn (): string => AccountResource::getUrl('edit', ['record' => $this->account])),
        ];
    }

    public function printUrl(): string
    {
        $query = array_filter([
            'fromdate' => $this->filterDate('fromdate'),
            'todate' => $this->filterDate('todate'),
        ], fn ($v) => $v !== null && $v !== '');

        return url('/admin/print/account-statement/'.$this->account).($query ? '?'.http_build_query($query) : '');
    }

    // ---------------------------------------------------------------- filters / data

    public function filterDate(string $field): ?string
    {
        $value = $this->getTableFilterState('date')[$field] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function data(): array
    {
        return $this->statement ??= self::build($this->account, $this->filterDate('fromdate'), $this->filterDate('todate'));
    }

    public function table(Table $table): Table
    {
        $amount = (int) cfg('amount_accuracy');

        return $table
            ->records(function (?array $filters): array {
                $this->statement = self::build(
                    $this->account,
                    self::filterValue($filters, 'fromdate'),
                    self::filterValue($filters, 'todate'),
                );

                return $this->statement['rows'];
            })
            ->paginated(false)
            ->striped()
            ->description(fn (): HtmlString => $this->closingBalanceDescription())
            ->columns([
                TextColumn::make('date')
                    ->label('Date')
                    ->weight('bold')
                    ->color('danger')
                    ->formatStateUsing(fn ($state) => $state === null ? '-' : LegacyList::fmtDate($state)),
                TextColumn::make('type')->label('Type')->wrap(),
                TextColumn::make('name')->label('Party Name / Account Name')->wrap(),
                TextColumn::make('doc_id')->label('ID')->weight('bold'),
                TextColumn::make('memo')->label('Memo')->wrap(),
                TextColumn::make('currency_debit')->label('Currency Debit')->color('success')->html()
                    ->alignEnd()
                    ->formatStateUsing(fn ($state, array $record) => PartyStatement::amountHtml($state, $amount, $record['currencyabb'])),
                TextColumn::make('currency_credit')->label('Currency Credit')->color('danger')->html()
                    ->alignEnd()
                    ->formatStateUsing(fn ($state, array $record) => PartyStatement::amountHtml($state, $amount, $record['currencyabb'])),
                TextColumn::make('currency_balance')->label('Currency Balance')->html()
                    ->alignEnd()
                    ->formatStateUsing(fn ($state, array $record) => PartyStatement::amountHtml($state, $amount, $record['currencyabb'])),
            ])
            ->filters([
                Filter::make('date')
                    ->label('Date')
                    ->schema([
                        DatePicker::make('fromdate')->label('From')->native(false)->displayFormat('d/m/Y')
                            ->default(fn () => $this->initialFrom),
                        DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y')
                            ->default(fn () => $this->initialTo),
                    ])
                    ->columns(2)
                    ->indicateUsing(function (array $data): array {
                        $out = [];
                        if ($data['fromdate'] ?? null) {
                            $out[] = 'From '.LegacyList::fmtDate($data['fromdate'], 'd/m/Y');
                        }
                        if ($data['todate'] ?? null) {
                            $out[] = 'To '.LegacyList::fmtDate($data['todate'], 'd/m/Y');
                        }

                        return $out;
                    }),
            ])
            ->recordActions([
                Action::make('edit')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('warning')
                    ->url(fn (array $record): ?string => $record['edit_url'])
                    ->openUrlInNewTab()
                    ->visible(fn (array $record): bool => filled($record['edit_url'])),
            ]);
    }

    /** The legacy <tfoot>: fetchaccountbal($id, $fromdate, $todate). */
    /** Export: whose statement it is. */
    protected function exportTitle(): string
    {
        $data = $this->data();

        return $this->getTitle().' · '.$data['branchname'].' : '.$data['accountname'].' ('.$data['currencyabb'].')';
    }

    /** Export: the statement's rows, then its closing balance (the table's description). */
    protected function exportSheets(): array
    {
        $sheet = TableExport::sheet($this, $this->exportTitle());
        $sheet['rows'][] = [];
        $sheet['rows'][] = [ReportCell::fromHtml('<b>'.$this->closingBalanceDescription()->toHtml().'</b>')];

        return [$sheet];
    }

    public function closingBalanceDescription(): HtmlString
    {
        $data = $this->data();

        return new HtmlString('Closing balance: '.PartyStatement::amountHtml(
            $data['balance'][1] ?? 0,
            (int) cfg('amount_accuracy'),
            $data['currencyabb']
        )->toHtml());
    }

    /** @param  array<string, mixed>|null  $filters */
    protected static function filterValue(?array $filters, string $field): ?string
    {
        $value = $filters['date'][$field] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    // ---------------------------------------------------------------- the statement

    /**
     * AccountstatementController::index() without the view, plus the running balance the
     * page shows (previous + debit − credit; credit − debit on Premium & Discount).
     *
     * @return array<string, mixed>
     */
    public static function build(int|string|null $id, ?string $getfromdate, ?string $gettodate): array
    {
        $id = (int) $id;
        $amount_accuracy = (int) cfg('amount_accuracy');

        $rowaccount = DB::table('tbl_account')->where('id', $id)->first();
        abort_unless((bool) $rowaccount, 404);

        $getfromdate = ($getfromdate === null || trim($getfromdate) === '') ? null : $getfromdate;
        $gettodate = ($gettodate === null || trim($gettodate) === '') ? null : $gettodate;

        $fromdate = $getfromdate === null ? '1970-01-01' : todbdate($getfromdate, '1970-01-01');
        $todate = $gettodate === null ? date('Y-m-d') : todbdate($gettodate, date('Y-m-d'));
        $range = [$fromdate, $todate];

        $currencyabb = (string) fetchcurrencyabb($rowaccount->currency);
        $branchname = (string) fetchbranchname($rowaccount->branch);
        // FTA plan R1.4: QuickBooks "1010 · Cash"
        $accountname = AccountCodes::label($rowaccount->code ?? null, (string) $rowaccount->name);
        $title = $branchname.' : '.$accountname.' ('.$currencyabb.')';

        // ---- opening balance ----
        if ($getfromdate === null) {
            $fetchbal = fetchaccountbal($id, null, '01/01/1970');
        } else {
            $fetchbal = fetchaccountbal($id, null, date('d/m/Y', (int) strtotime('-1 day', (int) strtotime(str_replace('/', '-', $getfromdate)))));
        }

        $currency_debit = 0.0;
        $currency_credit = 0.0;
        if ($fetchbal[1] > 0) {
            $currency_debit = abs($fetchbal[1]);
        } else {
            $currency_credit = abs($fetchbal[1]);
        }
        $currency_balance = (float) $fetchbal[1];

        $opening = compact('currency_debit', 'currency_credit', 'currency_balance');

        $ledger = self::ledgerRows($id, $range);

        // By date and time (the opening row leads), then the page walks the sorted rows.
        // ledgerRows() keeps the legacy sides (money in = credit); every row goes on its accounting side,
        // as in the General Ledger: money in = Debit, money out = Credit, balance = previous + debit − credit.
        $ledger = array_map(fn (array $r): array => array_merge($r, [
            'currency_debit' => $r['currency_credit'] ?? 0, 'currency_credit' => $r['currency_debit'] ?? 0,
        ]), sort_chronologically($ledger));

        // Premium & Discount prints sell − buy: a Sell premium in Credit, a Buy premium in Debit, the balance credit-positive
        $creditPositive = Account::isPremiumDiscount($rowaccount);
        if ($creditPositive) {
            $currency_balance = Account::capital($currency_balance);
        }

        $rows = [];
        $rows[] = [
            'date' => null,
            'type' => 'Opening Balance',
            'name' => '-',
            'doc_id' => '-',
            'memo' => '-',
            'currency_debit' => $currency_debit,
            'currency_credit' => $currency_credit,
            'currency_balance' => $currency_balance,
            'edit_url' => null,
            'currencyabb' => $currencyabb,
        ];

        $run = $currency_balance;
        foreach ($ledger as $r) {
            $move = (float) $r['currency_debit'] - (float) $r['currency_credit'];
            $run = round($run + ($creditPositive ? -$move : $move), $amount_accuracy);
            $r['currency_balance'] = $run;
            $r['currencyabb'] = $currencyabb;
            $rows[] = $r;
        }

        // ---- closing balance (legacy <tfoot>) ----
        // PORT-ERA FIX: the opening balance plus the period, i.e. the last row's balance. The legacy
        // fetchaccountbal($id, $fromdate, $todate) left the opening out, so a statement from a date showed only the period's net.
        $balance = fetchaccountbal($id, null, $gettodate);
        if ($creditPositive) {
            $balance[1] = Account::capital((float) $balance[1]);
        }

        return compact(
            'id', 'rowaccount', 'fromdate', 'todate', 'getfromdate', 'gettodate',
            'amount_accuracy', 'currencyabb', 'branchname', 'accountname', 'title',
            'opening', 'rows', 'balance'
        ) + ['branch' => $rowaccount->branch];
    }

    /**
     * "Party Name / Account Name" column (added 2026-12-05): who is on the other side of a row —
     * the party when the document has one, else the other account (QuickBooks "Name" / "Split"),
     * e.g. the payee of a cheque, the other bank of a transfer, the other side of a journal.
     * Shared with the Classic page (AccountstatementController); names are looked up once per id.
     */
    public static function counterparty(int|string|null $party, int|string|null $account): string
    {
        static $parties = [];
        static $accounts = [];

        if ((int) $party > 0) {
            return $parties[(int) $party] ??= trim((string) fetchpartyname($party));
        }
        if ((int) $account > 0) {
            return $accounts[(int) $account] ??= (function () use ($account): string {
                $row = DB::table('tbl_account')->where('id', (int) $account)->first(['name', 'code']);

                return $row ? AccountCodes::label($row->code ?? null, (string) $row->name) : '';
            })();
        }

        return '';
    }

    /**
     * The ledger rows in the exact order accountstatement.php emitted them.
     *
     * @param  array{0: string, 1: string}  $range
     * @return array<int, array<string, mixed>>
     */
    protected static function ledgerRows(int $id, array $range): array
    {
        $rows = [];

        $add = function (array $r) use (&$rows) {
            $rows[] = array_merge(['currency_debit' => 0.0, 'currency_credit' => 0.0, 'edit_url' => null, 'memo' => '', 'name' => ''], $r);
        };
        // the panel page of the record (App\Support\PanelLink): Classic is not linked from the panel
        $editUrl = fn (string $page, $rid): ?string => ($rid === '' || $rid === null) ? null : PanelLink::panelPage($page, (int) $rid);

        // Cheque (To): expense paid from this bank account
        foreach (DB::table('tbl_expense')->whereBetween('date', $range)->where('bank_account', $id)->get() as $rowexpense) {
            $rowexpensemain = DB::table('tbl_expense_main')->where('id', $rowexpense->expense_id)->first();
            $add([
                'date' => $rowexpense->date, 'time' => $rowexpensemain->created_at ?? null, 'type' => 'Cheque (To)', 'doc_id' => $rowexpensemain->id ?? '', 'memo' => $rowexpense->memo,
                'name' => self::counterparty($rowexpense->party, $rowexpense->expense_account),
                'currency_credit' => (float) $rowexpense->total,
                'edit_url' => $editUrl('editexpense', $rowexpensemain->id ?? ''),
            ]);
        }

        // Cheque (From): paid from this account; a post dated one on its cheque date, as in the balance (App\Support\PostDatedCheque)
        foreach (DB::table('tbl_expense')->whereBetween(DB::raw(PostDatedCheque::expenseBankDate()), $range)->where('expense_account', $id)->get() as $rowexpense) {
            $postdated = ChequePayment::isCheque($rowexpense->payment_mode) && PostDatedCheque::is($rowexpense->chequedate, $rowexpense->date);
            $rowexpensemain = DB::table('tbl_expense_main')->where('id', $rowexpense->expense_id)->first();
            $add([
                'date' => $postdated ? $rowexpense->chequedate : $rowexpense->date, 'time' => $rowexpensemain->created_at ?? null, 'type' => 'Cheque (From)'.($postdated ? PostDatedCheque::statementNote($rowexpense->date) : ''), 'doc_id' => $rowexpense->id, 'memo' => $rowexpense->memo,
                'name' => self::counterparty($rowexpense->party, $rowexpense->bank_account),
                'currency_debit' => (float) $rowexpense->total,
                'edit_url' => $editUrl('editexpense', $rowexpensemain->id ?? ''),
            ]);
        }

        // Income Debit / Credit lines on this income account (App\Support\IncomeDocument), VAT-free: Debit party
        // credits it (legacy side: currency_debit), Credit party gives the income back and debits it
        foreach (IncomeLedger::accountLines($id, $range) as $rowincome) {
            $credit = IncomeDocument::isCredit($rowincome->direction);
            $add([
                'date' => $rowincome->date, 'time' => $rowincome->created_at, 'type' => IncomeLedger::typeLabel($rowincome->direction),
                'doc_id' => IncomeDocument::number($rowincome->income_id), 'memo' => IncomeLedger::lineMemo($rowincome),
                'name' => self::counterparty($rowincome->party, 0),
                'currency_debit' => $credit ? 0.0 : (float) $rowincome->subtotal,
                'currency_credit' => $credit ? (float) $rowincome->subtotal : 0.0,
                'edit_url' => IncomeLedger::panelUrl($rowincome->income_id),
            ]);
        }

        // Currency Transaction
        foreach (DB::table('tbl_transaction_currency')->whereBetween(DB::raw(PostDatedCheque::paymentBankDate()), $range)->where('bank_account', $id)->get() as $rowcurrencytransaction) {
            $postdated = PostDatedCheque::isPayment($rowcurrencytransaction);
            $r = ['date' => $postdated ? $rowcurrencytransaction->chequedate : $rowcurrencytransaction->date, 'time' => $rowcurrencytransaction->created_at, 'doc_id' => $rowcurrencytransaction->id, 'memo' => $rowcurrencytransaction->memo, 'edit_url' => $editUrl('edittransactionc', $rowcurrencytransaction->id),
                'name' => self::counterparty($rowcurrencytransaction->party, 0)];
            $type = '';
            if ((int) $rowcurrencytransaction->type == 1) {
                $r['currency_debit'] = (float) $rowcurrencytransaction->amount;
                $type = 'Pay';
            } elseif ((int) $rowcurrencytransaction->type == 2) {
                $r['currency_credit'] = (float) $rowcurrencytransaction->amount;
                $type = 'Receive';
            }
            $r['type'] = 'Currency Transaction ('.$type.')'.($postdated ? PostDatedCheque::statementNote($rowcurrencytransaction->date) : '');
            $add($r);
        }

        // Bank Transfer
        $transfers = DB::table('tbl_bank_transfer')->whereBetween('date', $range)
            ->where(function ($q) use ($id) {
                $q->where('from_bank_account', $id)->orWhere('to_bank_account', $id);
            })->get();
        foreach ($transfers as $rowbanktransfer) {
            $r = ['date' => $rowbanktransfer->date, 'time' => $rowbanktransfer->created_at, 'doc_id' => $rowbanktransfer->id, 'memo' => $rowbanktransfer->memo, 'edit_url' => $editUrl('edittransferbt', $rowbanktransfer->id),
                'name' => self::counterparty(0, (int) $rowbanktransfer->from_bank_account === $id ? $rowbanktransfer->to_bank_account : $rowbanktransfer->from_bank_account)];
            $type = '';
            if ((int) $rowbanktransfer->from_bank_account == $id) {
                $r['currency_debit'] = (float) $rowbanktransfer->amount;
                $type = 'From';
            } elseif ((int) $rowbanktransfer->to_bank_account == $id) {
                $r['currency_credit'] = (float) $rowbanktransfer->to_amount;
                $type = 'To';
            }
            $r['type'] = 'Bank Transfer ('.$type.')';
            $add($r);
        }

        // Loan Given (no edit cell in legacy)
        foreach (DB::table('tbl_loan')->whereBetween('date', $range)->where('bank', $id)->get() as $rowloan) {
            $add([
                'date' => $rowloan->date, 'type' => 'Loan Given', 'doc_id' => $rowloan->id, 'memo' => $rowloan->memo,
                'name' => self::counterparty($rowloan->party, 0),
                'currency_credit' => (float) $rowloan->amount,
            ]);
        }

        // Loan Repayment (no edit cell in legacy; tbl_loan_repayment has no memo column)
        foreach (DB::table('tbl_loan_repayment')->whereBetween('date', $range)->where('bank', $id)->get() as $rowloan) {
            $add([
                'date' => $rowloan->date, 'type' => 'Loan Repayment', 'doc_id' => $rowloan->id, 'memo' => $rowloan->memo ?? '',
                'name' => self::counterparty(DB::table('tbl_loan')->where('id', $rowloan->loan_id)->value('party'), 0),
                'currency_debit' => (float) $rowloan->amount,
            ]);
        }

        // Journal (From)
        foreach (DB::table('tbl_journal')->whereBetween('date', $range)->where('from_account', $id)->where('from_party', 0)->get() as $rowjournal) {
            $add([
                'date' => $rowjournal->date, 'time' => $rowjournal->created_at, 'type' => 'Journal (From)', 'doc_id' => $rowjournal->id, 'memo' => $rowjournal->memo,
                'name' => self::counterparty($rowjournal->to_party, $rowjournal->to_account),
                'currency_debit' => (float) $rowjournal->amount,
                'edit_url' => $editUrl('editjournal', $rowjournal->id),
            ]);
        }

        // Journal (To)
        foreach (DB::table('tbl_journal')->whereBetween('date', $range)->where('to_account', $id)->where('to_party', 0)->get() as $rowjournal) {
            $add([
                'date' => $rowjournal->date, 'time' => $rowjournal->created_at, 'type' => 'Journal (To)', 'doc_id' => $rowjournal->id, 'memo' => $rowjournal->memo,
                'name' => self::counterparty($rowjournal->from_party, $rowjournal->from_account),
                'currency_credit' => (float) $rowjournal->amount,
                'edit_url' => $editUrl('editjournal', $rowjournal->id),
            ]);
        }

        return $rows;
    }
}
