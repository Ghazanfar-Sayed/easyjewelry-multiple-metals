<?php

namespace App\Models;

use App\Filament\Resources\SubAccounts\SubAccountResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent model for the legacy `tbl_subaccount` table.
 */
class SubAccount extends Model
{
    protected $table = 'tbl_subaccount';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    public const DUPLICATE = 'Duplicate Detail Type';

    /**
     * Add a detail type from inside the account form (QuickBooks "+ Add new" in the Detail Type list),
     * with the rules of the Detail Types page: a name, a type that page offers, unique (name, type).
     *
     * @return int|string the new id, or the reason it was not added
     */
    public static function addInline(string $name, int $type): int|string
    {
        $name = trim($name);

        if ($name === '') {
            return 'Enter the name of the detail type';
        }
        if (mb_strlen($name) > 200) {
            return 'The name may not be longer than 200 characters';
        }
        if (! in_array($type, SubAccountResource::TYPE_OPTION_CODES, true)) {
            return 'Choose the account type of the detail type';
        }
        if (DB::table('tbl_subaccount')->where('name', $name)->where('type', $type)->exists()) {
            return self::DUPLICATE;
        }

        try {
            return (int) DB::table('tbl_subaccount')->insertGetId(['name' => $name, 'type' => $type]);
        } catch (QueryException) {
            return self::DUPLICATE; // unique key (name, type)
        }
    }
}
