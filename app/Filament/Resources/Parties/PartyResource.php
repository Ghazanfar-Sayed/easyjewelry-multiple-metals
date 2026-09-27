<?php

namespace App\Filament\Resources\Parties;

use App\Filament\Resources\Parties\Pages\CreateParty;
use App\Filament\Resources\Parties\Pages\EditParty;
use App\Filament\Resources\Parties\Pages\ListParties;
use App\Filament\Resources\Parties\Schemas\PartyForm;
use App\Filament\Resources\Parties\Tables\PartiesTable;
use App\Models\Party;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for viewparties.php + modals/modaladdparty.php,
 * modaleditparty.php and modaleditpartyopening.php.
 */
class PartyResource extends Resource
{
    protected static ?string $model = Party::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Parties';

    protected static ?string $modelLabel = 'party';

    protected static ?string $pluralModelLabel = 'Parties';

    protected static ?string $navigationLabel = 'View Parties';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'party_name';

    /** Legacy party type codes (tbl_party.type) as viewparties.php labels them. */
    public const TYPES = [
        1 => 'Retail',
        2 => 'Business',
        3 => 'Partners',
        4 => 'Equities',
        5 => 'Online',
    ];

    /** The options the legacy add/edit modals offered (no separate "Equities"). */
    public const TYPE_OPTIONS = [
        1 => 'Retail',
        2 => 'Business',
        5 => 'Online',
        3 => 'Partners & Equities',
    ];

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewparties.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewparties');
    }

    /** viewparties.php: salesmen (role 2) saw the edit button disabled. */
    public static function canEdit(Model $record): bool
    {
        return Legacy::role() !== 2 && parent::canEdit($record);
    }

    /** viewparties.php: salesmen (role 2) saw the delete button disabled. */
    public static function canDelete(Model $record): bool
    {
        return Legacy::role() !== 2 && parent::canDelete($record);
    }

    public static function form(Schema $schema): Schema
    {
        return PartyForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PartiesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListParties::route('/'),
            'create' => CreateParty::route('/create'),
            'edit' => EditParty::route('/{record}/edit'),
        ];
    }

    /** id => abbreviation, as fetchselectoption($pdo,"tbl_currency","id","currency_abbreviation"). */
    public static function currencyOptions(): array
    {
        return DB::table('tbl_currency')->orderBy('id')->pluck('currency_abbreviation', 'id')->all();
    }

    /** All branches for branch-0 users, otherwise only the user's own branch (legacy modal rule). */
    public static function branchOptions(): array
    {
        if (Legacy::branch() === 0) {
            return DB::table('tbl_branch')->orderBy('id')->pluck('name', 'id')->all();
        }

        return [Legacy::branch() => (string) fetchbranchname(Legacy::branch())];
    }

    /** viewparties.php: the type label shown in the first (grouping) column. */
    public static function typeName(int|string|null $type): string
    {
        return self::TYPES[(int) $type] ?? 'Retail';
    }

    /**
     * The legacy modals posted every input, so an empty field became '' (and
     * an empty date '0000-00-00'); the tbl_party columns are NOT NULL.
     */
    public static function nullsToEmptyStrings(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($value === null) {
                $data[$key] = '';
            }
        }

        return $data;
    }
}
