<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The customer message printed in a box on the Sales / Purchase Fixing Hedge Voucher
 * (App\Support\HedgeFixingVoucher).
 *
 *  - the default: tbl_config.hedge_voucher_message (Settings > Printing, both UIs);
 *  - the override: print_message of a stand-alone fixing (tbl_fix_metal), or of the invoice / bill /
 *    opening that raised the hedge (its fixings are re-created on every re-save, so the document owns it).
 *
 * Stored value: NULL = follow the default; '' = explicitly no message; any other text = that text.
 * The entry fields are filled with what would print (the override, else the default), so on save a
 * text equal to the default is stored as NULL (keeps following the default when it changes later),
 * an emptied field as '' (no message), anything else as typed.
 *
 * Saving the field only ever writes this one column (and keeps a document's edited_at as it was):
 * amounts, fixings and ledgers are never touched.
 */
final class HedgeVoucherMessage
{
    public const FIELD = 'print_message';

    public const MAX_LENGTH = 1000;

    /** The default message of Settings > Printing ('' = none). */
    public static function default(): string
    {
        return self::clean(cfg('hedge_voucher_message', ''));
    }

    /** What prints for a stored override (NULL = the default). '' means: no box. */
    public static function resolve(?string $stored): string
    {
        return $stored === null ? self::default() : self::clean($stored);
    }

    /** tbl_config.hedge_voucher_message for what Settings > Printing posted (empty = NULL, no box). */
    public static function settingValue(mixed $value): ?string
    {
        $text = mb_substr(self::clean($value), 0, self::MAX_LENGTH);

        return $text === '' ? null : $text;
    }

    /** The value an entry field starts with: the stored override, else the default. */
    public static function fill(?string $stored): string
    {
        return self::resolve($stored);
    }

    /** The column value for what the user left in the field (see the class comment). */
    public static function toStored(mixed $value): ?string
    {
        $text = self::clean($value);

        if ($text === '') {
            return '';
        }

        return $text === self::default() ? null : mb_substr($text, 0, self::MAX_LENGTH);
    }

    /**
     * Classic forms: store the posted print_message of a saved document / fixing. A form without the
     * field (another page, an old tab) leaves the column as it is.
     */
    public static function storeFromRequest(string $table, int|string|null $id, Request $request): void
    {
        if ($request->exists(self::FIELD)) {
            self::store($table, $id, $request->input(self::FIELD));
        }
    }

    /** Filament forms: the same from the page's raw form state ($this->data). */
    public static function storeFromState(string $table, int|string|null $id, ?array $state): void
    {
        if (is_array($state) && array_key_exists(self::FIELD, $state)) {
            self::store($table, $id, $state[self::FIELD]);
        }
    }

    /** Write only print_message; tbl_invoice / tbl_bill / tbl_fix_metal keep their edited_at. */
    public static function store(string $table, int|string|null $id, mixed $value): void
    {
        if ((int) $id <= 0 || ! in_array($table, ['tbl_invoice', 'tbl_bill', 'tbl_opening', 'tbl_fix_metal'], true)) {
            return;
        }

        $update = [self::FIELD => self::toStored($value)];
        if ($table !== 'tbl_opening') {
            // these tables have "edited_at ... ON UPDATE CURRENT_TIMESTAMP": assigning the column its own
            // value keeps MySQL from stamping a just-created document as edited
            $update['edited_at'] = DB::raw('`edited_at`');
        }

        DB::table($table)->where('id', (int) $id)->update($update);
    }

    /** Trimmed text with \n line ends. */
    private static function clean(mixed $value): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", (string) $value));
    }
}
