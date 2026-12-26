<?php

namespace App\Filament\Resources\Incomes\Tables;

use App\Exceptions\EditConflictException;
use App\Filament\Resources\IncomeAudits\IncomeAuditResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Resources\Support\ResourcePermission;
use App\Filament\Support\ClosingDateFields;
use App\Models\IncomeMain;
use App\Support\DeletedTransaction;
use App\Support\EditGuard;
use App\Support\EditGuardRules;
use App\Support\IncomeDocument;
use App\Support\Legacy;
use App\Support\MoneyVoucher;
use App\Support\VoidRegister;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Income Debit / Credit list (the panel twin of the Classic /viewincomes, tbl_income_main): rows scoped
 * by branch, newest date first; Print opens /admin/print/income/{id} (income.print; somebody else's only
 * with "documents of all users"); Delete asks like ajaxdelete type 46 (closing-date password, edit lock).
 */
class IncomesTable
{
    /** ajaxdelete / ClosingDateRules::DELETE_TYPES type of an income document. */
    public const DELETE_TYPE = 46;

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('date', 'desc')
            ->striped()
            ->columns([
                TextColumn::make('id')->label('No.')->sortable()->weight('bold')
                    ->formatStateUsing(fn ($state) => IncomeDocument::number((int) $state))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('id', (int) preg_replace('/\D+/', '', $search))),
                LegacyList::dateColumn(),
                LegacyList::partyColumn('party', 'Party'),
                TextColumn::make('direction')->label('Direction')->badge()
                    ->formatStateUsing(fn ($state) => IncomeDocument::label($state))
                    ->color(fn ($state) => IncomeDocument::isCredit($state) ? 'danger' : 'success'),
                TextColumn::make('reference')->label('Reference')->searchable()->placeholder('-'),
                TextColumn::make('memo')->label('Memo')->searchable()->wrap()->toggleable(isToggledHiddenByDefault: true),
                LegacyList::moneyColumn('subtotal', 'Subtotal'),
                LegacyList::moneyColumn('vat', 'VAT'),
                LegacyList::moneyColumn('total', 'Total'),
                TextColumn::make('currency')->label('Currency')
                    ->formatStateUsing(fn ($state) => (string) fetchcurrencyabb($state)),
                LegacyList::branchColumn(),
                LegacyList::userColumn('creator', 'Creator')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                LegacyList::dateRangeFilter(),
                LegacyList::branchFilter(),
                SelectFilter::make('direction')->label('Direction')->options(IncomeDocument::OPTIONS),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (IncomeMain $record) => IncomeAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                LegacyList::printLink(fn (IncomeMain $record) => route('admin.print.income', ['id' => $record->id]))
                    ->tooltip(fn (IncomeMain $record) => 'Print '.IncomeDocument::title($record))
                    ->visible(fn (IncomeMain $record) => MoneyVoucher::canPrint('income.print', $record->creator)),
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning'),
                self::deleteAction(),
            ]);
    }

    /**
     * Delete, with the rules of the Classic list (ajaxdelete type 46): income.delete, the closing-date
     * password for a closed period (none for a filed VAT period) and nobody else editing it.
     */
    public static function deleteAction(): Action
    {
        return Action::make('delete')->label('Delete')
            ->icon(Heroicon::OutlinedTrash)->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Are you sure?')
            ->modalDescription('Once deleted, you will not be able to recover the income document !')
            ->modalSubmitActionLabel('Delete')
            ->schema(fn (IncomeMain $record) => ClosingDateFields::deleteSchema(self::DELETE_TYPE, $record->getKey()))
            ->authorize(fn ($livewire) => ResourcePermission::allows($livewire, 'delete'))
            ->action(function (IncomeMain $record, array $data, Action $action) {
                $id = (int) $record->getKey();
                if (! ClosingDateFields::authorizeDeleteWith(self::DELETE_TYPE, $id, $data)) {
                    $action->halt();
                }

                try {
                    foreach (EditGuardRules::deleteDocs(self::DELETE_TYPE) as $doc) {
                        EditGuard::guardLock($doc, $id, Legacy::userId() ?: null, 'It was not deleted.');
                    }
                } catch (EditConflictException $e) {
                    Notification::make()->danger()->title('Not deleted !')->body($e->getMessage())->persistent()->send();
                    $action->halt();
                }

                $userId = Legacy::userId();
                DB::transaction(fn () => DeletedTransaction::during(self::DELETE_TYPE, $id, $userId, fn () => IncomeDocument::delete($id, $userId)));
                VoidRegister::setReason(null);
                Notification::make()->success()->title(IncomeDocument::number($id).' deleted')->send();
            });
    }
}
