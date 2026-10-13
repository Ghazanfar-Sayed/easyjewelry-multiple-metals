<?php

namespace App\Filament\Resources\Salesmen;

use App\Filament\Resources\Salesmen\Pages\CreateSalesman;
use App\Filament\Resources\Salesmen\Pages\EditSalesman;
use App\Filament\Resources\Salesmen\Pages\ListSalesmen;
use App\Filament\Resources\Salesmen\Schemas\SalesmanForm;
use App\Filament\Resources\Salesmen\Tables\SalesmenTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Salesman;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Salesmen (classic viewsalesmen + modals/modaladdsalesman / modaleditsalesman, ajaxdelete type 41):
 * the people invoices are made out to, see App\Models\Salesman. Like Users without role / password.
 */
class SalesmanResource extends Resource
{
    use HasPermissions;

    /** Role permissions salesman.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'salesman';

    protected static ?string $model = Salesman::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $modelLabel = 'salesman';

    protected static ?string $pluralModelLabel = 'Salesmen';

    protected static ?string $navigationLabel = 'Salesmen';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewsalesmen');
    }

    /** Same rows as the classic list: the salesmen of the session branch. */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        branch_scope($query, 'branch', Legacy::sessionBranch());

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return SalesmanForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SalesmenTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalesmen::route('/'),
            'create' => CreateSalesman::route('/create'),
            'edit' => EditSalesman::route('/{record}/edit'),
        ];
    }

    /**
     * Delete — or, for a salesman an invoice uses, make inactive (Salesman::deleteOrDeactivate()).
     * Disabled for an inactive salesman that cannot be deleted.
     */
    public static function deleteOrDeactivateAction(): Action
    {
        $used = fn (Salesman $record): bool => Salesman::isUsed($record->id);

        return Action::make('deleteOrDeactivate')
            ->label(fn (Salesman $record) => $used($record) ? 'Make inactive' : 'Delete')
            ->icon(fn (Salesman $record) => $used($record) ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedTrash)
            ->color(fn (Salesman $record) => $used($record) ? 'warning' : 'danger')
            ->requiresConfirmation()
            ->modalHeading('Are you sure?')
            ->modalDescription(fn (Salesman $record) => $used($record)
                ? 'This salesman is used by invoices, so it cannot be deleted. It will be made inactive (no longer offered on new invoices) !'
                : 'Once deleted, you will not be able to recover the salesman !')
            ->modalSubmitActionLabel(fn (Salesman $record) => $used($record) ? 'Make inactive' : 'Delete')
            ->authorize(fn (Salesman $record): bool => self::canDelete($record))
            ->disabled(fn (Salesman $record): bool => $used($record) && ! $record->active)
            ->tooltip(fn (Salesman $record): ?string => $used($record)
                ? ($record->active ? 'Used by invoices: it can only be made inactive' : 'Inactive (used by invoices, cannot be deleted)')
                : null)
            ->action(function (Salesman $record, $livewire): void {
                $result = Salesman::deleteOrDeactivate($record->id);

                Notification::make()->success()
                    ->title($result === 'deleted' ? 'Salesman deleted' : 'Salesman made inactive')
                    ->send();

                if ($livewire instanceof EditSalesman) {
                    if ($result === 'deleted') {
                        $livewire->redirect(self::getUrl('index'));
                    } else {
                        $record->refresh();
                        $livewire->refreshFormData(['active']);
                    }
                }
            });
    }
}
