<?php

namespace App\Filament\Resources\Branches;

use App\Filament\Resources\Branches\Pages\CreateBranch;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Resources\Branches\Schemas\BranchForm;
use App\Filament\Resources\Branches\Tables\BranchesTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Branch;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewbranches.php + modals/modaladdbranch.php + modaleditbranch.php.
 */
class BranchResource extends Resource
{
    use HasPermissions;

    /** Role permissions branch.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'branch';

    protected static ?string $model = Branch::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $modelLabel = 'branch';

    protected static ?string $pluralModelLabel = 'Branches';

    protected static ?string $navigationLabel = 'View Branches';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewbranches');
    }

    /** Licence limit from config/main.php ($branch_limit -> config('legacy.branch_limit')). */
    public static function branchLimit(): int
    {
        return (int) config('legacy.branch_limit', 4);
    }

    /**
     * Legacy includes/branchlimit.php deleted every branch beyond the licence
     * limit; the panel refuses to create more instead.
     */
    public static function limitReached(): bool
    {
        return Branch::query()->count() >= self::branchLimit();
    }

    public static function form(Schema $schema): Schema
    {
        return BranchForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BranchesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBranches::route('/'),
            'create' => CreateBranch::route('/create'),
            'edit' => EditBranch::route('/{record}/edit'),
        ];
    }
}
