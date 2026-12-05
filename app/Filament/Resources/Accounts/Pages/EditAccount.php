<?php

namespace App\Filament\Resources\Accounts\Pages;

use App\Filament\Pages\Reports\AccountStatement;
use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\Accounts\Actions\AccountOpeningAction;
use App\Filament\Resources\Accounts\Tables\AccountsTable;
use App\Filament\Support\GuardsEditConflict;
use App\Models\Account;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

class EditAccount extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = AccountResource::class;

    /** The legacy modal reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /** Legacy ajaxedit type 13: select "type" or "type-parentcategory" when a sub account is set. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['subaccount'] = (int) ($data['type'] ?? 0) !== (int) ($data['parentcategory'] ?? 0)
            ? (int) $data['parentcategory']
            : null;

        $data['is_subaccount'] = (int) ($data['parent_account'] ?? 0) > 0;
        $data['parent_account'] = (int) ($data['parent_account'] ?? 0) ?: null;

        return $data;
    }

    /**
     * Legacy update: parentcategory = sub account id or the type itself. The account type never
     * changes; the detail type may, to another of the same type or none (QuickBooks).
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $type = (int) $this->record->type;
        $data['type'] = $type;
        if ($this->record->isShareholders()) {
            $data['subaccount'] = null;
        }

        if ($error = Account::detailTypeError($type, $data['subaccount'] ?? null, $this->record->parentcategory)) {
            throw ValidationException::withMessages(['data.subaccount' => $error]);
        }

        return AccountResource::applyParentCategory($data);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('statement')
                ->label('Statement')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('info')
                ->url(fn (Account $record) => AccountStatement::getUrl(['account' => $record->id])),
            AccountOpeningAction::make(),
            DeleteAction::make()
                ->disabled(fn (Account $record) => AccountsTable::inUse($record))
                ->tooltip(fn (Account $record) => AccountsTable::deleteTip($record)),
        ];
    }
}
