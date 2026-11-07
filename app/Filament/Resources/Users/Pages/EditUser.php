<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\GuardsEditConflict;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\DB;

class EditUser extends EditRecord
{
    use GuardsEditConflict;

    protected static string $resource = UserResource::class;

    /** The legacy modals reloaded the list after saving. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            UserResource::generatePasswordAction(),
            UserResource::softDeleteAction(),
        ];
    }

    /** modaledituser.php updated only username, useremail, branch, role. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return [
            'username' => (string) $data['username'],
            'useremail' => strtolower(trim((string) $data['useremail'])),
            'branch' => (int) $data['branch'],
            'role' => (int) $data['role'],
        ];
    }

    /** Legacy: delete from tbl_token_auth where username = <new e-mail> (drops the "remember me" tokens). */
    protected function afterSave(): void
    {
        DB::table('tbl_token_auth')->where('username', strtolower((string) $this->record->useremail))->delete();
        $this->refreshEditGuard(saved: true);
    }
}
