<?php

namespace App\Filament\Resources\Accounts\Tables;

use App\Filament\Pages\Reports\AccountStatement;
use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\Accounts\Actions\AccountOpeningAction;
use App\Models\Account;
use App\Services\CorporateTaxService;
use App\Support\AccountCodes;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "View Accounts" list (legacy viewaccounts.php): accounts of the user's
 * branch with their type path, currency, branch and current balance
 * (fetchaccountbal). Delete is disabled once expenses or bank transfers
 * reference the account.
 */
class AccountsTable
{
    /** fetchaccountbal() once per row: [name, balance, currency id, currency abb] */
    public static function balance(Account $account): array
    {
        static $cache = [];

        return $cache[$account->id] ??= fetchaccountbal($account->id);
    }

    /** The Balance column: a Shareholders account prints as capital. */
    public static function shown(Account $account): float
    {
        $balance = (float) self::balance($account)[1];

        return $account->isShareholders() ? Account::capital($balance) : $balance;
    }

    /**
     * viewaccounts.php / ajaxdelete type 13 rule: the delete button is disabled
     * when tbl_expense (expense_account | bank_account) or tbl_bank_transfer
     * (from_bank_account | to_bank_account) references the account, and for the accounts of a
     * Corporate Tax provision journal (CorporateTaxService::lockedAccount()).
     */
    public static function inUse(Account $account): bool
    {
        static $cache = [];

        if ($account->isShareholders() || CorporateTaxService::lockedAccount($account->id) !== null) {
            return true;
        }

        if (isset($cache[$account->id])) {
            return $cache[$account->id];
        }

        $inUse = DB::table('tbl_expense')
            ->where('expense_account', $account->id)
            ->orWhere('bank_account', $account->id)
            ->exists()
            || DB::table('tbl_bank_transfer')
                ->where('from_bank_account', $account->id)
                ->orWhere('to_bank_account', $account->id)
                ->exists();

        return $cache[$account->id] = $inUse;
    }

    /** Why the delete action is disabled. */
    public static function deleteTip(Account $account): ?string
    {
        if ($account->isShareholders()) {
            return 'The total of the partner parties: it can be edited but not deleted';
        }
        if (($year = CorporateTaxService::lockedAccount($account->id)) !== null) {
            return 'Used by the Corporate Tax provision for FY '.$year.': it cannot be deleted';
        }

        return self::inUse($account) ? 'Account is in use and cannot be deleted' : null;
    }

    public static function configure(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy', 2);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('id')
            ->striped()
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                // FTA plan R1.4: the QuickBooks account number (a Shareholders account: the system one)
                TextColumn::make('code')->label('Account No.')->sortable()->searchable()->placeholder('—')
                    ->state(fn (Account $record) => $record->isShareholders() ? AccountCodes::system('shareholders') : $record->code),
                TextColumn::make('type')->label('Account Type')->badge()->sortable()
                    ->formatStateUsing(fn (Account $record) => AccountResource::typePath($record)),
                TextColumn::make('name')->label('Name')->sortable()->searchable()->weight('bold')
                    // QuickBooks: where a sub-account sits
                    ->description(fn (Account $record) => Account::subAccountOf($record->id)),
                TextColumn::make('description')->label('Description')->searchable()->wrap()->limit(60)
                    ->state(fn (Account $record) => new HtmlString((string) $record->description))->html(),
                TextColumn::make('balance')->label('Balance')->alignEnd()
                    ->state(fn (Account $record) => number_format(self::shown($record), $amountAccuracy).' '.self::balance($record)[3])
                    ->color(fn (Account $record) => self::shown($record) < 0 ? 'danger' : null),
                TextColumn::make('currency')->label('Currency')
                    ->state(fn (Account $record) => (string) fetchcurrencyabb($record->currency)),
                TextColumn::make('branch')->label('Branch')->weight('bold')
                    ->state(fn (Account $record) => (string) fetchbranchname($record->branch)),
            ])
            ->filters([
                SelectFilter::make('type')->options(AccountResource::allTypeOptions()),
                SelectFilter::make('branch')->options(fn () => AccountResource::branchOptions()),
            ])
            ->recordActions([
                Action::make('statement')
                    ->label('Statement')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->color('info')
                    ->url(fn (Account $record) => AccountStatement::getUrl(['account' => $record->id])),
                EditAction::make(),
                AccountOpeningAction::make(),
                DeleteAction::make()
                    ->disabled(fn (Account $record) => self::inUse($record))
                    ->tooltip(fn (Account $record) => self::deleteTip($record))
                    ->successNotification(Notification::make()->success()->title('Account deleted')),
            ]);
    }
}
