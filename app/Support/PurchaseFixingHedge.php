<?php

namespace App\Support;

use App\Filament\Support\TransactionMath;
use App\Models\PurchaseFixing;
use Illuminate\Support\Facades\DB;

/**
 * The metal fixing (tbl_fix_metal.purchase_fixing_id) a Purchase Fixing voucher raises when its
 * Fixing Type is Hedge — shared by the Classic pages (PurchasefixingController /
 * EditpurchasefixingController) and the panel writer (PurchaseFixingWriter), like
 * DocumentFixing::raise() is shared by every save of a hedged bill / invoice.
 *
 * Semantics (App\Support\HedgeFixing, the hedged Fix purchase bill): a hedge voucher prices the
 * supplier's metal at the fixed rate and settles it in money, so the supplier keeps a metal account
 * — the SELL direction (type 1: grams down, money up). The fixing's amount follows
 * HedgeFixing::amount(total, totalmaking): net_amount − additional_charges, so the voucher's rounding
 * and discount are absorbed by the fixing and the additional charges stay the money the supplier
 * keeps outside it (the making's role in a hedged bill). Its Rate (g) is the voucher's fixed
 * metal_rate_aed per gram and Rate (Ounce) that rate in $ per ounce at the $/AED rate.
 *
 * Fixing Type = Normal never creates a tbl_fix_metal row. Every save of the voucher deletes and
 * re-inserts its row (replace()); its delete drops it (drop()).
 */
final class PurchaseFixingHedge
{
    /** Fixing Type = Hedge raises a fixing; Normal does not. */
    public static function raises(mixed $fixingType): bool
    {
        return (int) $fixingType === PurchaseFixing::TYPE_HEDGE;
    }

    /**
     * Insert the voucher's fixing when it is Hedge. No-op for Normal.
     *
     * @param  array  $post  PurchasefixingController::readPost() output
     * @param  array  $computed  PurchasefixingController::compute() output
     * @return int|null the tbl_fix_metal id, null for a Normal voucher
     */
    public static function raise(int $purchaseFixingId, array $post, array $computed, int $userid): ?int
    {
        if (! self::raises($post['fixing_type'])) {
            return null;
        }

        $memo = 'Purchase Fixing #'.$purchaseFixingId;
        $metalexchangerate = (float) cfg('usd_aed_rate', 3.674);

        return (int) DB::table('tbl_fix_metal')->insertGetId([
            'fixingrefnumber' => $memo,
            // a hedge voucher settles the fixed metal in money: the supplier keeps a metal account
            // (App\Support\HedgeFixing::type('bill', FIX), like a hedged Fix purchase bill)
            'type' => HedgeFixing::type('bill', HedgeFixing::FIX),
            'metalozrate' => TransactionMath::gToOz($computed['metal_rate_aed'], $metalexchangerate),
            'metalgrate' => $computed['metal_rate_aed'],
            'metalexchangerate' => $metalexchangerate,
            'date' => $post['date'],
            'party' => $post['party'],
            'currency' => $post['currency'],
            'exchangerate' => $post['exchangerate'],
            'memo' => $memo,
            'pweight' => $post['pure_weight'],
            // HedgeFixing::amount() semantics: net less the additional charges the supplier keeps —
            // rounding and discount are absorbed by the fixing
            'amount' => HedgeFixing::amount($computed['net_amount'], $post['additional_charges']),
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
     * @return int|null the tbl_fix_metal id, null for a Normal voucher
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
}
