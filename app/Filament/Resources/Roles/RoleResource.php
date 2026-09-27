<?php

namespace App\Filament\Resources\Roles;

use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Filament\Resources\Roles\Tables\RolesTable;
use App\Models\Role;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Route;
use UnitEnum;

/**
 * tbl_role editor: which legacy pages (allowedurls) each role may open.
 * The legacy app had no UI for this; the rules are evaluated by
 * App\Support\LegacyAccess and the allowed.url middleware.
 */
class RoleResource extends Resource
{
    /** tbl_role.allowedurls value that grants every page (the Admin row). */
    public const ALL = 'all';

    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $modelLabel = 'role';

    protected static ?string $pluralModelLabel = 'Roles';

    protected static ?string $navigationLabel = 'Roles';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    /** Admin only (role 1). */
    public static function canAccess(): bool
    {
        return (int) (auth()->user()->role ?? 0) === 1;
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
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }

    /**
     * Every GET page route inside the allowed.url group of routes/web.php,
     * as ['<name>.php' => '<name>'] - the values tbl_role.allowedurls holds.
     */
    public static function pageOptions(): array
    {
        static $options = null;

        if ($options !== null) {
            return $options;
        }

        $options = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            if (! in_array('allowed.url', $route->gatherMiddleware(), true)) {
                continue;
            }
            $name = $route->getName();
            if (! $name) {
                continue;
            }
            $options[$name.'.php'] = $name;
        }

        ksort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    /** "a.php,b.php" -> ['a.php', 'b.php'] */
    public static function explodeUrls(?string $raw): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $raw))));
    }
}
