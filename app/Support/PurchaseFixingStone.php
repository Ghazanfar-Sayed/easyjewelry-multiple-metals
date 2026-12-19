<?php

namespace App\Support;

use App\Models\PurchaseFixing;
use Illuminate\Support\Facades\DB;

/**
 * The stones of a Fixing & Premium voucher (tbl_purchase_fixing.stone_weight / stone_rate /
 * stone_value), like the WinGold Item Details popup: the stone weight comes off the gross weight
 * (net_weight = the metal, Actual Pure Wt. defaults to it) and the stones are priced apart from the
 * metal, stone_value = stone weight × stone rate (base currency per gram).
 *
 * The stone value is never part of the metal's price: the voucher's fixing (PurchaseFixingHedge)
 * leaves it out, and ONE tbl_journal row (tbl_journal.purchase_fixing_id) carries it between the
 * party and the "Stone Value" P&L account (an Other Income account, tbl_account.type 4, one per
 * branch, made on first use), the way the premium goes to Premium & Discount:
 *
 *   Buy    Dr Stone Value, Cr the supplier — we owe the stones too, a cost (Other income goes down)
 *   Sell   Dr the customer, Cr Stone Value — they owe the stones too, an income (Other income goes up)
 *
 * So the party is owed / owes the whole net amount (metal + premium + stones), nothing vanishes.
 * The journal follows every save of the voucher and goes with its delete (PurchaseFixingPremium::drop()
 * drops every journal of the voucher); the Journals pages never change it.
 */
final class PurchaseFixingStone
{
    /** Name of the account the stone value goes to, made per branch when it does not exist yet. */
    public const ACCOUNT_NAME = 'Stone Value';

    /** tbl_account.type of that account: Other Income (a P&L account), like Premium & Discount. */
    public const ACCOUNT_TYPE = PurchaseFixingPremium::ACCOUNT_TYPE;

    /** The stone value of the voucher in the base currency (PurchasefixingController::compute()). */
    public static function value(array $computed): float
    {
        return (float) ($computed['stone_value'] ?? 0);
    }

    /**
     * Post the voucher's stone value as one journal; nothing when it has no stones.
     *
     * @param  array  $post  PurchasefixingController::readPost() output
     * @param  array  $computed  PurchasefixingController::compute() output (stone_value)
     */
    public static function post(int $purchaseFixingId, array $post, array $computed, int $userid): ?int
    {
        $number = PurchaseFixing::numberOf((object) ['id' => $purchaseFixingId, 'position' => $post['position'] ?? null]);
        $memo = 'Fixing & Premium '.$number.' — Stones '.number_format((float) ($post['stone_weight'] ?? 0), 3).' g @ '
            .number_format((float) ($post['stone_rate'] ?? 0), 2).' '.fetchcurrencyabb(1).'/g';

        return PurchaseFixingPremium::journal($purchaseFixingId, $post, fn () => self::account((int) $post['branch']), self::value($computed), $memo, $userid);
    }

    /** The branch's Stone Value account, made (Other Income, base currency) when missing. */
    public static function account(int $branch): int
    {
        $id = DB::table('tbl_account')->where('branch', $branch)->where('type', self::ACCOUNT_TYPE)
            ->where('name', self::ACCOUNT_NAME)->orderBy('id')->value('id');

        return $id !== null ? (int) $id : (int) DB::table('tbl_account')->insertGetId([
            'name' => self::ACCOUNT_NAME,
            'type' => self::ACCOUNT_TYPE,
            'parentcategory' => self::ACCOUNT_TYPE,
            'description' => 'Stones on Fixing & Premium vouchers (stone weight x stone rate): a cost when we buy, an income when we sell.',
            'currency' => 1,
            'branch' => $branch,
            'opening_edit_date' => date('Y-m-d'),
            'opening_editor' => 0,
            'currency_opening_balance' => 0,
        ]);
    }
}
