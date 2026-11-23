<?php

namespace App\Filament\Resources\Parties;

use App\Filament\Resources\Parties\Pages\CreateParty;
use App\Filament\Resources\Parties\Pages\EditParty;
use App\Filament\Resources\Parties\Pages\ListParties;
use App\Filament\Resources\Parties\Schemas\PartyForm;
use App\Filament\Resources\Parties\Tables\PartiesTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Party;
use App\Models\PartyType;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for viewparties.php + modals/modaladdparty.php,
 * modaleditparty.php and modaleditpartyopening.php.
 */
class PartyResource extends Resource
{
    use HasPermissions;

    /** Role permissions party.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'party';

    protected static ?string $model = Party::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Parties';

    protected static ?string $modelLabel = 'party';

    protected static ?string $pluralModelLabel = 'Parties';

    protected static ?string $navigationLabel = 'View Parties';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'party_name';

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewparties.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewparties');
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

    /** The add form's branch multi-select: "All Branches" (Party::ALL_BRANCHES) + every branch. */
    public static function branchSelectOptions(): array
    {
        return [Party::ALL_BRANCHES => 'All Branches'] + DB::table('tbl_branch')->orderBy('id')->pluck('name', 'id')->all();
    }

    /** viewparties.php: the type label shown in the first (grouping) column (tbl_party_type). */
    public static function typeName(int|string|null $type): string
    {
        return PartyType::name($type);
    }

    /** The tbl_party columns of a submitted add form: every column as posted, codes as integers, no branches. */
    public static function columnsToAdd(array $data): array
    {
        unset($data['branches']);

        $data = self::nullsToEmptyStrings($data);
        $data['type'] = (int) $data['type'];
        $data['currency'] = (int) $data['currency'];

        // the contact number with its dialling code and the nationality from the country list
        $data = PartyForm::withContact($data);

        // FTA plan F3: the tax profile, with its nullable dates (after the '' of the legacy columns)
        return PartyForm::withTax($data);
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
