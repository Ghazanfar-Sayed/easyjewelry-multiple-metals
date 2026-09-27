<?php

namespace App\Filament\Resources\Journals;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Journals\Pages\CreateJournal;
use App\Filament\Resources\Journals\Pages\EditJournal;
use App\Filament\Resources\Journals\Pages\ListJournals;
use App\Filament\Resources\Journals\Pages\ViewJournal;
use App\Filament\Resources\Journals\Schemas\JournalForm;
use App\Filament\Resources\Journals\Tables\JournalsTable;
use App\Models\Journal;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Filament replacement for viewjournals.php ("Journals > View Journals") plus the
 * enterjournal.php / editjournal.php entry pages ("Enter Journal" / "Edit Journal").
 */
class JournalResource extends Resource
{
    protected static ?string $model = Journal::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Journals';

    protected static ?string $modelLabel = 'journal';

    protected static ?string $pluralModelLabel = 'Journals';

    protected static ?string $navigationLabel = 'View Journals';

    protected static ?int $navigationSort = 1;

    /** Value prefix of the party entries in the legacy combined From / To select. */
    public const PARTY_PREFIX = 'P-';

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewjournals.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewjournals');
    }

    /** The legacy "Enter Journal" sidebar link / button required enterjournal.php. */
    public static function canCreate(): bool
    {
        return LegacyAccess::allows('enterjournal');
    }

    /** The legacy list showed Edit to everyone who could open the list. */
    public static function canEdit(Model $record): bool
    {
        return true;
    }

    public static function form(Schema $schema): Schema
    {
        return JournalForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return JournalsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJournals::route('/'),
            'create' => CreateJournal::route('/create'),
            'view' => ViewJournal::route('/{record}'),
            'edit' => EditJournal::route('/{record}/edit'),
        ];
    }

    // ------------------------------------------------------------------
    // The legacy combined select: fetchselectaccount(type 1) + fetchselectaccount(type 2)
    // + fetchselectparty(partytext = 1, partybal = 1) -> values <account id> or "P-<party id>"
    // ------------------------------------------------------------------

    /** Every account (bank-like + expense/income) of the branch / currency, listed up front. */
    public static function sideAccountOptions(int|string|null $branch, int|string|null $currency): array
    {
        return ExpenseResource::accountOptions($branch, 1, $currency)
            + ExpenseResource::accountOptions($branch, 2, $currency);
    }

    /** Search results: matching accounts, then matching parties ("Party > name contact (balance ABB)"). */
    public static function sideSearch(string $search, int|string|null $branch, int|string|null $currency): array
    {
        $out = [];
        foreach (self::sideAccountOptions($branch, $currency) as $id => $label) {
            if ($search === '' || stripos($label, $search) !== false) {
                $out[$id] = $label;
            }
        }

        return $out + ExpenseResource::partySearch($search, $branch, $currency, withBalance: true, prefixed: true);
    }

    /** Label of a stored value ("P-<id>" party or account id). */
    public static function sideLabel(int|string|null $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (self::isParty($value)) {
            return ExpenseResource::partyLabel(self::sideId($value), withBalance: true, prefixed: true);
        }

        return ExpenseResource::accountLabel($value) ?: null;
    }

    /** Legacy: strpos($input, 'P') !== false ? 1 : 0 */
    public static function isParty(int|string|null $value): bool
    {
        return str_contains((string) $value, 'P');
    }

    /** Legacy: (int) str_replace('P-', '', $input) */
    public static function sideId(int|string|null $value): int
    {
        return (int) str_replace(self::PARTY_PREFIX, '', (string) $value);
    }

    /** Stored (account, party flag) -> select value, as the legacy edit page's setValue() did. */
    public static function sideValue(int|string|null $account, int|string|null $partyFlag): string
    {
        return ((int) $partyFlag === 1 ? self::PARTY_PREFIX : '').(int) $account;
    }
}
