<?php

namespace App\Support;

use App\Filament\Support\TransactionMath;
use App\Models\PurchaseFixing;
use Illuminate\Support\Facades\DB;

/**
 * The metal fixing (tbl_fix_metal.purchase_fixing_id) a Purchase Fixing voucher raises — shared by
 * the Classic pages (PurchasefixingController / EditpurchasefixingController) and the panel writer
 * (PurchaseFixingWriter), like DocumentFixing::raise() is shared by every save of a hedged bill /
 * invoice. Fixing is only dealing: no effect on stock at all — it agrees the price, turning grams
 * on the supplier's metal account into money on their money account. It never touches stock tables
 * or Purchases — Metal (purchase_gold).
 *
 *   Normal  an ordinary purchase-side fixing, exactly what /fixmetal's "Buy (Currency to Metal)"
 *           does (HedgeFixing::BUY, type 0): it takes the voucher's pure weight off the supplier's
 *           metal account and puts what we now owe on their money account. Amount = the voucher's
 *           net amount (metal value + premium + rounding − discount + additional charges), in the
 *           voucher's currency at its exchange rate (PurchaseFixingPosting::documentAmount()).
 *   Hedge   unchanged from before: the SELL direction (type 1), the supplier keeps a metal account;
 *           amount = net − additional_charges (HedgeFixing::amount() semantics, rounding and
 *           discount absorbed by the fixing).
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
     * Insert the voucher's fixing: the BUY direction for a Normal voucher, the SELL one for a
     * Hedge voucher (see the class comment).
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
            // Normal: an ordinary purchase-side fixing (BUY, like /fixmetal's "Currency to Metal").
            // Hedge: the supplier keeps a metal account (SELL, like a hedged Fix purchase bill).
            'type' => $hedge ? HedgeFixing::type('bill', HedgeFixing::FIX) : HedgeFixing::BUY,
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
}
