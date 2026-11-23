<?php

namespace App\Services\EInvoice;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shop's connection data at the e-invoicing provider, in tbl_config (provider-neutral; the API key is in .env):
 *  - einvoice_taxpayer_id  the shop's id at the provider (Wafeq: txpay_…, sent as x-ae-taxpayer-id)
 *  - einvoice_grant_id     optional grant id (Wafeq: tgr_…, sent as x-ae-grant-id)
 *  - einvoice_inbound_cursor / einvoice_inbound_last_sync  where the received-documents sync carries on and when
 *    it last ran (App\Services\EInvoice\Inbound\InboundSync)
 * Read fresh from the table each time (a sync updates them while the request runs).
 */
class Connection
{
    public const COLUMNS = ['einvoice_taxpayer_id', 'einvoice_grant_id', 'einvoice_inbound_cursor', 'einvoice_inbound_last_sync'];

    /** Columns stored as '' (not NULL) when empty. */
    private const STRINGS = ['einvoice_taxpayer_id', 'einvoice_grant_id'];

    public static function get(string $column): ?string
    {
        if (! in_array($column, self::COLUMNS, true) || ! Schema::hasColumn('tbl_config', $column)) {
            return null;
        }
        $value = DB::table('tbl_config')->where('id', 1)->value($column);

        return $value === null || trim((string) $value) === '' ? null : trim((string) $value);
    }

    public static function taxpayerId(): ?string
    {
        return self::get('einvoice_taxpayer_id');
    }

    public static function grantId(): ?string
    {
        return self::get('einvoice_grant_id');
    }

    public static function inboundCursor(): ?string
    {
        return self::get('einvoice_inbound_cursor');
    }

    public static function lastSync(): ?string
    {
        return self::get('einvoice_inbound_last_sync');
    }

    /** The settings fields (General Settings › Tax › E-invoicing) => label. */
    public const SETTINGS = [
        'einvoice_taxpayer_id' => 'Taxpayer ID at the e-invoicing provider',
        'einvoice_grant_id' => 'Grant ID',
    ];

    public const MAX_ID = 100;

    /**
     * The taxpayer / grant id of a settings form, checked: trimmed, at most MAX_ID characters of letters, digits,
     * "_", "-", ".", ":". Only the fields the form carries (a form without them keeps the stored values).
     *
     * @return array{0: array<string, string>, 1: ?array{field: string, message: string}}
     */
    public static function fromInput(array $input): array
    {
        $values = [];
        foreach (self::SETTINGS as $column => $label) {
            if (! array_key_exists($column, $input)) {
                continue;
            }
            $value = trim((string) $input[$column]);
            if (mb_strlen($value) > self::MAX_ID) {
                return [[], ['field' => $column, 'message' => $label.' is at most '.self::MAX_ID.' characters.']];
            }
            if ($value !== '' && ! preg_match('/^[A-Za-z0-9_.:\-]+$/', $value)) {
                return [[], ['field' => $column, 'message' => $label.' may only hold letters, digits and _ - . : (as the provider shows it).']];
            }
            $values[$column] = $value;
        }

        return [$values, null];
    }

    /** Save some of the columns (null / '' clears). @param  array<string, ?string>  $values */
    public static function save(array $values): void
    {
        $row = [];
        foreach ($values as $column => $value) {
            if (! in_array($column, self::COLUMNS, true)) {
                throw new \InvalidArgumentException('Not an e-invoicing connection column: '.$column);
            }
            $value = trim((string) $value);
            $row[$column] = in_array($column, self::STRINGS, true) ? $value : ($value === '' ? null : $value);
        }
        if ($row !== []) {
            DB::table('tbl_config')->where('id', 1)->update($row);
        }
    }
}
