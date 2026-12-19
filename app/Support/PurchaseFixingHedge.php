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
 * Amount = the voucher's net amount less its premium and plus its discount (metal value + rounding +
 * additional charges), in the voucher's currency at its exchange rate
 * (PurchaseFixingPosting::documentAmount()): premium, discount and stones are never part of the metal's
 * price, they go to the Premium & Discount / Stone Value P&L accounts as the voucher's own journals
 * (App\Support\PurchaseFixingPremium, App\Support\PurchaseFixingStone), so the party is owed / owes the whole net amount, nothing vanishes. Fixing Type = Hedge is Normal
 * labelled Hedge (the owner's option a): exactly the same rows, steered by the position like Normal,
 * the fixing's memo only marked "(Hedge)".
 *
 * The voucher itself posts nothing else: the fixing row and the premium journal carry everything,
 * exactly once. Its Rate (g) is the voucher's fixed metal_rate_aed per gram and Rate (Ounce) that
 * rate in $ per ounce at the $/AED rate; metal_type_id is the voucher's metal. Every save of the
 * voucher deletes and re-inserts its row (replace()); its delete drops it (drop()).
 */
final class PurchaseFixingHedge
{
    /** Every voucher raises its fixing, in its position's direction (Hedge = Normal labelled Hedge). */
    public static function raises(mixed $fixingType): bool
    {
        return true;
    }

    /**
     * Insert the voucher's fixing (and its premium / discount journals, PurchaseFixingPremium) in its
     * position's direction: BUY for a Buy voucher, SELL for a
     * Sell one — Fixing Type = Hedge is Normal labelled Hedge (the same row, its memo marked
     * "(Hedge)"; see the class comment).
     *
     * @param  array  $post  PurchasefixingController::readPost() output
     * @param  array  $computed  PurchasefixingController::compute() output
     * @return int the tbl_fix_metal id
     */
    public static function raise(int $purchaseFixingId, array $post, array $computed, int $userid): ?int
    {
        $memo = 'Fixing & Premium #'.$purchaseFixingId.(self::isHedge($post['fixing_type']) ? ' (Hedge)' : '');
        $metalexchangerate = (float) cfg('usd_aed_rate', 3.674);

        PurchaseFixingPremium::post($purchaseFixingId, $post, $computed, $userid);
        PurchaseFixingStone::post($purchaseFixingId, $post, $computed, $userid);

        return (int) DB::table('tbl_fix_metal')->insertGetId([
            'fixingrefnumber' => $memo,
            // Buy: an ordinary purchase-side fixing (BUY, like /fixmetal's "Currency to Metal").
            // Sell: its mirror ("Metal to Currency"). Hedge follows the position like Normal (option a).
            'type' => self::isSell($post['position'] ?? null) ? HedgeFixing::SELL : HedgeFixing::BUY,
            'metalozrate' => TransactionMath::gToOz($computed['metal_rate_aed'], $metalexchangerate),
            'metalgrate' => $computed['metal_rate_aed'],
            'metalexchangerate' => $metalexchangerate,
            'date' => $post['date'],
            'party' => $post['party'],
            'currency' => $post['currency'],
            'exchangerate' => $post['exchangerate'],
            'memo' => $memo,
            'pweight' => $post['pure_weight'],
            // the net amount less the premium, the stones and plus the discount (their own journals,
            // PurchaseFixingPremium / PurchaseFixingStone) in the voucher's currency — metal value +
            // rounding + additional charges (Hedge like Normal, option a)
            'amount' => self::fixingAmount($post, $computed),
            'metal_type_id' => $post['metal'],
            'branch' => $post['branch'],
            'creator' => $userid,
            'purchase_fixing_id' => $purchaseFixingId,
        ]);
    }

    /**
     * The fixing's amount in the voucher's currency: the net amount less what goes to its own
     * journals — the premium less the discount (PurchaseFixingPremium) and the stone value
     * (PurchaseFixingStone) — so metal value + rounding + additional charges.
     *
     * @param  array  $post  PurchasefixingController::readPost() output
     * @param  array  $computed  PurchasefixingController::compute() output
     */
    public static function fixingAmount(array $post, array $computed): float
    {
        return PurchaseFixingPosting::documentAmount(
            (float) $computed['net_amount'] - PurchaseFixingPremium::share($post, $computed) - PurchaseFixingStone::value($computed),
            $post['exchangerate'],
        );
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

    /** Drop the voucher's fixing and its premium / stone journals (the voucher's delete, or replace()'s first step). */
    public static function drop(int $purchaseFixingId): void
    {
        PurchaseFixingPremium::drop($purchaseFixingId);
        DB::table('tbl_fix_metal')->where('purchase_fixing_id', $purchaseFixingId)->delete();
    }

    /** The tbl_fix_metal id the voucher raised (its Hedge Voucher prints it), or null. */
    public static function fixingId(int $purchaseFixingId): ?int
    {
        $id = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $purchaseFixingId)->orderBy('id')->value('id');

        return $id !== null ? (int) $id : null;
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
