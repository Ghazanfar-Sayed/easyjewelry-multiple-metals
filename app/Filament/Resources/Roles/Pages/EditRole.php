<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Support\GuardsEditConflict;
use App\Models\Role;
use App\Support\Permissions;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditRole extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = RoleResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn (Role $record) => RoleResource::deleteBlockedReason($record) !== null)
                ->tooltip(fn (Role $record) => RoleResource::deleteBlockedReason($record)),
        ];
    }

    /** tbl_role_permission rows -> the Resources / Pages / Special checkboxes. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [...$data, ...Permissions::toForm($this->getRecord()->permissionNames())];
    }

    /** Name, then the permissions (which also rewrite allowedurls). The Admin role keeps "all". */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Role $record */
        return DB::transaction(function () use ($record, $data) {
            $record->update(['name' => trim((string) $data['name'])]);
            $record->syncPermissions(Permissions::fromForm($data));

            return $record;
        });
    }
}
