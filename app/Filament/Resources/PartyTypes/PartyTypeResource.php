<?php

namespace App\Filament\Resources\PartyTypes;

use App\Filament\Resources\PartyTypes\Pages\CreatePartyType;
use App\Filament\Resources\PartyTypes\Pages\EditPartyType;
use App\Filament\Resources\PartyTypes\Pages\ListPartyTypes;
use App\Filament\Resources\PartyTypes\Schemas\PartyTypeForm;
use App\Filament\Resources\PartyTypes\Tables\PartyTypesTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\PartyType;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Party types (classic viewpartytypes + modals/modaladdpartytype / modaleditpartytype): the
 * user-defined groups of parties (tbl_party.type), see App\Models\PartyType.
 */
class PartyTypeResource extends Resource
{
    use HasPermissions;

    /** Role permissions party_type.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'party_type';

    protected static ?string $model = PartyType::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Parties';

    protected static ?string $modelLabel = 'party type';

    protected static ?string $pluralModelLabel = 'Party Types';

    protected static ?string $navigationLabel = 'Party Types';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewpartytypes');
    }

    public static function form(Schema $schema): Schema
    {
        return PartyTypeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PartyTypesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPartyTypes::route('/'),
            'create' => CreatePartyType::route('/create'),
            'edit' => EditPartyType::route('/{record}/edit'),
        ];
    }
}
