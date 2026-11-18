<?php

namespace App\Filament\Pages\Openings;

use App\Filament\Pages\Reports\ReportPage;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\AccountOpeningAudits\AccountOpeningAuditResource;
use App\Filament\Resources\Accounts\AccountResource;
use App\Models\Account;
use App\Models\Party;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for accountopenings.php (AccountopeningsController) —
 * "Openings > Account Openings": the opening balance of every account of the
 * visible branch(es).
 *
 * Legacy rules reproduced 1:1:
 *  - accounts are branch-scoped with the session sentinel;
 *  - the type name comes from tbl_account.type (1 Bank … 9 Loan) and accounts of
 *    type 10 ("Opening Balance Equities") are skipped entirely;
 *  - when type != parentcategory the type reads "<Type> > <sub-account name>";
 *  - an account that was never edited (opening_editor = 0) shows "-" for editor and
 *    edit date and 0 for the balance;
 *  - the name cell appends the account currency: "<name> (<CUR>)";
 *  - the balance is printed with cfg('amount_accuracy') and the account currency.
 *
 * Deviations from the legacy page, both display-only:
 *  - the legacy "Branch" column printed tbl_account.id (a copy/paste slip — the ID
 *    column right next to it printed the same value); it shows the branch name here;
 *  - the legacy hid Type / Subtype / ID and used them as a DataTables rowGroup
 *    header; Filament groups Eloquent queries only, so they stay visible columns.
 */
class AccountOpenings extends ReportPage
{
    use PrintsReport;

    protected static string|UnitEnum|null $navigationGroup = 'Openings';

    protected static ?string $navigationLabel = 'Account Openings';

    protected static ?string $title = 'Account Openings';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'account-openings';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('accountopenings');
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    protected function filterComponents(): array
    {
        return [
            TextInput::make('search')
                ->label('Account name contains')
                ->placeholder('All accounts'),
        ];
    }

    /** accounttypename() of the legacy helpers, inlined by accountopenings.php. */
    public static function typeName(int|string|null $type): string
    {
        return match ((int) $type) {
            1 => 'Bank',
            2 => 'Expense',
            3 => 'Sales Income',
            4 => 'Other Income',
            5 => 'Liability',
            6 => 'Current Asset',
            7 => 'Fix/Deposit Asset',
            8 => 'Long Term Liability',
            9 => 'Loan',
            default => '',
        };
    }

    /**
     * AccountopeningsController::index().
     *
     * @return array<int, array<string, mixed>>
     */
    public static function build(?string $search = null): array
    {
        $amountAccuracy = self::amountAccuracy();

        $accounts = branch_scope(DB::table('tbl_account'), 'branch', Legacy::sessionBranch())
            ->when(filled($search), fn ($q) => $q->where('name', 'like', '%'.$search.'%'))
            ->get();

        $rows = [];

        foreach ($accounts as $account) {
            // legacy: type 10 rows were skipped with continue; a Shareholders account is a total
            if (in_array((int) $account->type, [10, Account::SHAREHOLDERS], true)) {
                continue;
            }

            $type = self::typeName($account->type);
            $isParent = ($account->type == $account->parentcategory);
            $subaccount = $isParent ? '-' : (string) fetchsubaccountname($account->parentcategory);

            if (! $isParent) {
                $type .= ' > '.$subaccount;
            }

            if ((int) $account->opening_editor === 0) {
                $opening_editor = '-';
                $opening_edit_date = '-';
                $currency_opening_balance = 0;
            } else {
                $opening_editor = (string) fetchusername($account->opening_editor);
                $opening_edit_date = date('d/M/Y', strtotime((string) $account->opening_edit_date));
                $currency_opening_balance = $account->currency_opening_balance;
            }

            $rows[] = [
                '_id' => (int) $account->id,
                'type' => self::bold(e($type)),
                'subtype' => self::bold(e($subaccount)),
                'id' => (int) $account->id,
                'name' => e((string) $account->name).' ('.e((string) fetchcurrencyabb($account->currency)).')',
                'branch' => self::bold(e((string) fetchbranchname($account->branch))),
                'edit_date' => $opening_edit_date,
                'editor' => $opening_editor,
                'currency_balance' => number_format((float) $currency_opening_balance, $amountAccuracy)
                    .' <b>'.e((string) fetchcurrencyabb($account->currency)).'</b>',
                'from' => (int) $account->opening_from_party !== 0 ? Party::nameOf($account->opening_from_party) : '-',
            ];
        }

        return $rows;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => self::build(
                is_string($this->filter('search')) ? $this->filter('search') : null,
            ))
            ->paginated(false)
            ->striped()
            ->columns([
                self::cell('type', 'Type'),
                self::cell('subtype', 'Subtype'),
                TextColumn::make('id')->label('ID')->weight('bold'),
                self::cell('name', 'Name')->wrap(),
                self::cell('branch', 'Branch'),
                TextColumn::make('edit_date')->label('Edit Date')->weight('bold')->color('danger'),
                TextColumn::make('editor')->label('Editor'),
                self::cell('currency_balance', 'Currency Opening Balance')->alignEnd(),
                TextColumn::make('from')->label('From')->wrap(),
            ])
            ->recordActions([
                Action::make('log')
                    ->label('Log')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('info')
                    ->url(fn (array $record): string => AccountOpeningAuditResource::urlForDocument((int) $record['_id']))
                    ->visible(Legacy::role() === 1),
                Action::make('edit')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('warning')
                    ->url(fn (array $record): string => array_key_exists('edit', AccountResource::getPages())
                        ? AccountResource::getUrl('edit', ['record' => $record['_id']])
                        : url('/viewaccounts')),
            ]);
    }
}
