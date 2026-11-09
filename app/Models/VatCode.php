<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Eloquent model for `tbl_vat_code` (not in the legacy app): the VAT code of a metal item
 * (tbl_item.vat_code_id). A code with a rate above 0 is taxable; an item with a code takes its
 * `taxable` flag (1 taxable, 2 non-taxable) from it, and the invoice / bill lines read that flag.
 */
class VatCode extends Model
{
    protected $table = 'tbl_vat_code';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    /** The code an item gets from a karat preset: SR when taxable, ZR when not (the seeded codes). */
    public const PRESETS = [1 => 'SR', 2 => 'ZR'];

    /**
     * The FTA tax codes (Requirements Document, Appendix 3; FTA plan F4). They cannot be deleted or
     * renamed: the lines of saved documents and the VAT reports refer to them by code.
     */
    public const FTA_CODES = ['SR', 'ZR', 'EX', 'OS', 'RC', 'IG', 'OA', 'IA'];

    /** tbl_vat_code.kind: chosen on items / set by the tax-code rules / for VAT return corrections. */
    public const KIND_ITEM = 'item';

    public static function isFtaCode(?string $code): bool
    {
        return in_array(strtoupper((string) $code), self::FTA_CODES, true);
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'vat_code_id');
    }

    protected static function booted(): void
    {
        static::saved(fn (VatCode $code) => self::syncItems((int) $code->getKey()));
    }

    /** After a rate change: the items of the code follow its taxable flag. */
    public static function syncItems(int $id): void
    {
        $taxable = self::taxableFor($id);
        if ($taxable !== null) {
            DB::table('tbl_item')->where('vat_code_id', $id)->where('taxable', '<>', $taxable)->update(['taxable' => $taxable]);
        }
    }

    /** tbl_item.taxable of an item with a code of this rate: 1 taxable, 2 non-taxable. */
    public static function taxableOf(float|int|string|null $rate): int
    {
        return (float) $rate > 0 ? 1 : 2;
    }

    /** The taxable flag a code gives its items, null for no code (id NULL or 0, or unknown). */
    public static function taxableFor(int|string|null $id): ?int
    {
        $rate = (int) $id > 0 ? DB::table('tbl_vat_code')->where('id', (int) $id)->value('rate') : null;

        return $rate === null ? null : self::taxableOf($rate);
    }

    /**
     * The code a karat preset picks for its taxable flag: SR / ZR when they exist, otherwise the
     * first code of that kind; null when there is none.
     */
    public static function presetFor(int $taxable): ?int
    {
        $codes = DB::table('tbl_vat_code')->orderBy('id')->get(['id', 'code', 'rate']);
        $preset = $codes->firstWhere('code', self::PRESETS[$taxable] ?? null)
            ?? $codes->first(fn (object $code) => self::taxableOf($code->rate) === $taxable);

        return $preset === null ? null : (int) $preset->id;
    }

    /**
     * The fields of a classic Add / Edit VAT Code modal (code<suffix>, name<suffix>, rate<suffix>):
     * the code in capitals, the rate within 0–100; null when the code or the name is empty.
     *
     * @return array{code: string, name: string, rate: float}|null
     */
    public static function fieldsFrom(Request $request, string $suffix): ?array
    {
        $code = strtoupper(trim((string) $request->input('code'.$suffix)));
        $name = trim((string) $request->input('name'.$suffix));

        if ($code === '' || $name === '') {
            return null;
        }

        return [
            'code' => mb_substr($code, 0, 20),
            'name' => mb_substr($name, 0, 100),
            'rate' => round(min(100, max(0, (float) $request->input('rate'.$suffix))), 2),
        ];
    }

    /** "SR — Standard Rated (5%)" */
    public static function label(object $code): string
    {
        return $code->code.' — '.$code->name.' ('.rtrim(rtrim(number_format((float) $code->rate, 2, '.', ''), '0'), '.').'%)';
    }

    /** id => label, for the item forms: the "item" codes (RC / IG are set by the rules, OA / IA are corrections). */
    public static function options(): array
    {
        return DB::table('tbl_vat_code')
            ->when(Schema::hasColumn('tbl_vat_code', 'kind'), fn ($q) => $q->where('kind', self::KIND_ITEM))
            ->orderBy('code')->get()
            ->mapWithKeys(fn (object $code) => [(int) $code->id => self::label($code)])->all();
    }
}
