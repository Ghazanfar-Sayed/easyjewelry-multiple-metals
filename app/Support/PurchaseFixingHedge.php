<?php

namespace App\Support;

use App\Filament\Support\TransactionMath;
use App\Models\PurchaseFixing;
use Illuminate\Support\Facades\DB;

/**
 * The metal fixing (tbl_fix_metal.purchase_fixing_id) a Fixing & Premium voucher raises — shared
 * by the Classic pages (PurchasefixingController / EditpurchasefixingController) and the panel
 * writer (PurchaseFixingWriter), like DocumentFixing::raise() is shared by every save of a hedged
 * bill / invoice. Fixing is only dealing: no effect on stock at all — it agrees the price, turning
 * grams on the party's metal account into money on their money account. It never touches stock
 * tables or Purchases — Metal (purchase_gold).
 *
 *   Buy     an ordinary purchase-side fixing, exactly /fixmetal's "Buy (Currency to Metal)"
 *           (HedgeFixing::BUY, type 0): it takes the voucher's pure weight off the supplier's metal
 *           account and puts what we now owe on their money account.
 *   Sell    the mirror, /fixmetal's "Sell (Metal to Currency)" (HedgeFixing::SELL, type 1): the
 *           pure weight goes on the customer's metal account and the amount against their money
 *           account (they owe us). Receipts settle it instead of payments.
 *
 * Amount = the voucher's net amount (metal value + premium + rounding − discount + additional
 * charges), in the voucher's currency at its exchange rate (PurchaseFixingPosting::documentAmount()).
 * Fixing Type = Hedge keeps its earlier semantics exactly (the SELL direction, amount = net −
 * additional_charges; the owner is being asked separately what Hedge should mean — the position
 * does not change it).
 *
 * Either way the voucher itself posts nothing directly: the one fixing row carries everything,
 * exactly once. Its Rate (g) is the voucher's fixed metal_rate_aed per gram and Rate (Ounce) that
 * rate in $ per ounce at the $/AED rate; metal_type_id is the voucher's metal. Every save of the
 * voucher deletes and re-inserts its row (replace()); its delete drops it (drop()).
 */
final class PurchaseFixingHedge
{
    /** Every voucher raises its fixing (Normal the BUY direction, Hedge the SELL one). */
    public static function raises(mixed $fixingType): bool
    {
        return true;
    }

    /**
     * Insert the voucher's fixing in its position's direction: BUY for a Buy voucher, SELL for a
     * Sell one (a Hedge fixing keeps the SELL direction whatever the position — see the class
     * comment).
     *
     * @param  array  $post  PurchasefixingController::readPost() output
     * @param  array  $computed  PurchasefixingController::compute() output
     * @return int the tbl_fix_metal id
     */
    public static function raise(int $purchaseFixingId, array $post, array $computed, int $userid): ?int
    {
        $memo = 'Fixing & Premium #'.$purchaseFixingId;
        $metalexchangerate = (float) cfg('usd_aed_rate', 3.674);
        $hedge = self::isHedge($post['fixing_type']);

        return (int) DB::table('tbl_fix_metal')->insertGetId([
            'fixingrefnumber' => $memo,
            // Buy: an ordinary purchase-side fixing (BUY, like /fixmetal's "Currency to Metal").
            // Sell: its mirror ("Metal to Currency"). Hedge keeps its earlier SELL direction.
            'type' => $hedge
                ? HedgeFixing::type('bill', HedgeFixing::FIX)
                : (self::isSell($post['position'] ?? null) ? HedgeFixing::SELL : HedgeFixing::BUY),
            'metalozrate' => TransactionMath::gToOz($computed['metal_rate_aed'], $metalexchangerate),
            'metalgrate' => $computed['metal_rate_aed'],
            'metalexchangerate' => $metalexchangerate,
            'date' => $post['date'],
            'party' => $post['party'],
            'currency' => $post['currency'],
            'exchangerate' => $post['exchangerate'],
            'memo' => $memo,
            'pweight' => $post['pure_weight'],
            // Normal: the whole net amount in the voucher's currency. Hedge: net − charges
            // (HedgeFixing::amount() semantics — unchanged from before).
            'amount' => $hedge
                ? HedgeFixing::amount($computed['net_amount'], $post['additional_charges'])
                : PurchaseFixingPosting::documentAmount($computed['net_amount'], $post['exchangerate']),
            'metal_type_id' => $post['metal'],
            'branch' => $post['branch'],
            'creator' => $userid,
            'purchase_fixing_id' => $purchaseFixingId,
        ]);
    }

    /**
     * Every save of the voucher deletes and re-inserts its fixing (the DocumentFixing::raise rule):
     * the row's type, weights, rates and amount always follow the voucher.
     *
     * @param  array  $post  PurchasefixingController::readPost() output
     * @param  array  $computed  PurchasefixingController::compute() output
     * @return int|null the tbl_fix_metal id
     */
    public static function replace(int $purchaseFixingId, array $post, array $computed, int $userid): ?int
    {
        self::drop($purchaseFixingId);

        return self::raise($purchaseFixingId, $post, $computed, $userid);
    }

    /** Drop the voucher's fixing (the voucher's delete, or replace()'s first step). */
    public static function drop(int $purchaseFixingId): void
    {
        DB::table('tbl_fix_metal')->where('purchase_fixing_id', $purchaseFixingId)->delete();
    }

    /** Fixing Type = Hedge (unchanged semantics from before). */
    public static function isHedge(mixed $fixingType): bool
    {
        return (int) $fixingType === PurchaseFixing::TYPE_HEDGE;
    }

    /** Position = Sell (Metal to Currency); anything else is the Buy default. */
    public static function isSell(mixed $position): bool
    {
        return (int) $position === PurchaseFixing::POSITION_SELL;
    }
}
