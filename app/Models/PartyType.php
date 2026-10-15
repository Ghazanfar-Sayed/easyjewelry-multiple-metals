<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent model for `tbl_party_type` (not in the legacy app): the types users group parties by
 * (tbl_party.type holds the id).
 *
 * What a type does is decided by its flags, not its id:
 *  - is_partner: the party belongs in the "Partners & Equities" block of the balance sheets and
 *    is left out of Party Balances and the balance sheets' "Party Balance" line;
 *  - no_trn: the TRN field is cleared and locked on the party forms (legacy Retail rule).
 *
 * The legacy codes keep their ids, and four of them are still referred to by id: the dashboard
 * Retail / Wholesale panes (1, 2), the Online badge colour (5), and 3 as the main partner
 * type. Those BUILT_IN types can be renamed but neither deleted nor have their flags changed.
 */
class PartyType extends Model
{
    public const RETAIL = 1;

    public const BUSINESS = 2;

    public const PARTNERS = 3;

    public const ONLINE = 5;

    public const BUILT_IN = [self::RETAIL, self::BUSINESS, self::PARTNERS, self::ONLINE];

    protected $table = 'tbl_party_type';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['is_partner' => 'boolean', 'no_trn' => 'boolean'];

    /** @var array<int, object>|null id => row, cached for the request */
    protected static ?array $rows = null;

    protected static function booted(): void
    {
        static::saved(fn () => self::flush());
        static::deleted(fn () => self::flush());
    }

    public function parties(): HasMany
    {
        return $this->hasMany(Party::class, 'type');
    }

    public function isBuiltIn(): bool
    {
        return in_array((int) $this->getKey(), self::BUILT_IN, true);
    }

    /** @return array<int, object> */
    public static function rows(): array
    {
        return self::$rows ??= DB::table('tbl_party_type')->orderBy('id')->get()->keyBy('id')->all();
    }

    public static function flush(): void
    {
        self::$rows = null;
    }

    /** id => name, in id order (the built-in types first). @return array<int, string> */
    public static function options(): array
    {
        return array_map(fn (object $row) => (string) $row->name, self::rows());
    }

    /** The type's name; an id without a row (an old code) prints as "Type <id>". */
    public static function name(int|string|null $id): string
    {
        return (string) (self::rows()[(int) $id]->name ?? 'Type '.(int) $id);
    }

    public static function isPartner(int|string|null $id): bool
    {
        return (bool) (self::rows()[(int) $id]->is_partner ?? false);
    }

    public static function hasNoTrn(int|string|null $id): bool
    {
        return (bool) (self::rows()[(int) $id]->no_trn ?? false);
    }

    /** Badge colour (Filament name) of the type, shared by the parties list and the daily report. */
    public static function color(int|string|null $id): string
    {
        return match (true) {
            self::isPartner($id) => 'warning',
            (int) $id === self::BUSINESS => 'info',
            (int) $id === self::ONLINE => 'success',
            default => 'gray',
        };
    }

    /** Types shown in the balance sheets' "Partners & Equities" block. @return list<int> */
    public static function partnerIds(): array
    {
        return array_keys(array_filter(self::rows(), fn (object $row) => (bool) $row->is_partner));
    }

    /** Customer / supplier types: Party Balances and the balance sheets' "Party Balance" line. @return list<int> */
    public static function regularIds(): array
    {
        return array_keys(array_filter(self::rows(), fn (object $row) => ! $row->is_partner));
    }
}
