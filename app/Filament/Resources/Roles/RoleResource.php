<?php

namespace App\Filament\Resources\Roles;

use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Filament\Resources\Roles\Tables\RolesTable;
use App\Models\Role;
use App\Support\Legacy;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Roles and their permissions (tbl_role + tbl_role_permission, see App\Support\Permissions):
 * create a role, tick what it may do per resource (view / create / edit / delete / print), which
 * other pages it may open, and assign it to users on the Users page.
 */
class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $modelLabel = 'role';

    protected static ?string $pluralModelLabel = 'Roles';

    protected static ?string $navigationLabel = 'Roles';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    /** Admin only (role 1): anyone who can edit roles can give themselves every permission. */
    public static function canAccess(): bool
    {
        return Legacy::role() === 1;
    }

    public static function form(Schema $schema): Schema
    {
        return RoleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RolesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }

    /** Why a role cannot be deleted, or null when it can. */
    public static function deleteBlockedReason(Role $role): ?string
    {
        return $role->deleteBlockedReason();
    }
}
