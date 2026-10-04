<?php

namespace App\Filament\Resources\Schemes;

use App\Filament\Resources\Schemes\Pages\CreateScheme;
use App\Filament\Resources\Schemes\Pages\ListSchemes;
use App\Filament\Resources\Schemes\Pages\SchemeParticipantPayments;
use App\Filament\Resources\Schemes\Pages\SchemeParticipants;
use App\Filament\Resources\Schemes\Schemas\SchemeForm;
use App\Filament\Resources\Schemes\Tables\SchemesTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Scheme;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

use function Filament\Support\original_request;

/**
 * Filament replacement for viewschemes.php, createscheme.php,
 * schemeparticipants.php, schemeparticipantdetail.php and
 * modals/modaladdschemepayment.php.
 */
class SchemeResource extends Resource
{
    use HasPermissions;

    /** Role permissions scheme.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'scheme';

    protected static ?string $model = Scheme::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Scheme';

    protected static ?string $modelLabel = 'scheme';

    protected static ?string $pluralModelLabel = 'Schemes';

    protected static ?string $navigationLabel = 'View Schemes';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewschemes');
    }

    /** Legacy sidebar had "Create Scheme" (createscheme.php) before "View Schemes". */
    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        $items[] = NavigationItem::make('Create Scheme')
            ->group(static::getNavigationGroup())
            ->sort(1)
            ->url(fn () => static::getUrl('create'))
            ->isActiveWhen(fn (): bool => original_request()->routeIs(CreateScheme::getRouteName()))
            ->visible(fn () => LegacyAccess::allows('createscheme'));

        return $items;
    }

    public static function form(Schema $schema): Schema
    {
        return SchemeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SchemesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSchemes::route('/'),
            'create' => CreateScheme::route('/create'),
            'participants' => SchemeParticipants::route('/{record}/participants'),
            'participant' => SchemeParticipantPayments::route('/{record}/participants/{participant}'),
        ];
    }
}
