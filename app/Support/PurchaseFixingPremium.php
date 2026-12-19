<?php

namespace App\Support;

use App\Models\PurchaseFixing;
use Illuminate\Support\Facades\DB;

/**
 * The premium and the discount of a Fixing & Premium voucher go to the "Premium & Discount" P&L
 * account (an Other Income account, tbl_account.type 4, one per branch, made on first use), never
 * into the price of the metal: the voucher's fixing (App\Support\PurchaseFixingHedge) carries the
 * net amount less the premium and plus the discount (metal value + rounding + additional charges),
 * and one tbl_journal row each (tbl_journal.purchase_fixing_id) carries the premium and the discount
 * between the party and that account:
 *
 *   Buy   premium:  Dr Premium & Discount, Cr the supplier — a cost, Other income goes down (minus)
 *         discount: Dr the supplier, Cr Premium & Discount — they let us pay less, an income (plus)
 *   Sell  premium:  Dr the customer, Cr Premium & Discount — an income, Other income goes up (plus)
 *         discount: Dr Premium & Discount, Cr the customer — we let them pay less, a cost (minus)
 *
 * A negative premium (a discount on the metal rate) or a negative discount posts the other way
 * round. The journals are in the voucher's currency at its exchange rate, like the fixing; they
 * follow every save of the voucher (deleted and re-inserted) and go with its delete, and the
 * Journals pages never change them.
 */
final class PurchaseFixingPremium
{
    /** Name of the account the premium goes to, made per branch when it does not exist yet. */
    public const ACCOUNT_NAME = 'Premium & Discount';

    /** tbl_account.type of that account: Other Income (a P&L account; TradingProfitService). */
    public const ACCOUNT_TYPE = 4;

    /**
     * The part of the voucher's net amount that goes to Premium & Discount instead of the fixing, in
     * the base currency: the premium less the discount.
     *
     * @param  array  $post  PurchasefixingController::readPost() output (discount)
     * @param  array  $computed  PurchasefixingController::compute() output (premium_value)
     */
    public static function share(array $post, array $computed): float
    {
        return (float) ($computed['premium_value'] ?? 0) - (float) ($post['discount'] ?? 0);
    }

    /**
     * Post the voucher's premium (premium_value) and discount (base currency) as one journal each;
     * nothing for a 0.
     *
     * @param  array  $post  PurchasefixingController::readPost() output (branch, party, currency,
     *                       exchangerate, date, position, discount)
     * @param  array  $computed  PurchasefixingController::compute() output (premium_value)
     * @return list<int> the tbl_journal ids
     */
    public static function post(int $purchaseFixingId, array $post, array $computed, int $userid): array
    {
        $number = PurchaseFixing::numberOf((object) ['id' => $purchaseFixingId, 'position' => $post['position'] ?? null]);
        $premium = (float) ($computed['premium_value'] ?? 0);

        // signed so that positive = Dr the account on a Buy (a cost of buying)
        $parts = [
            [$premium, $premium < 0 ? 'Discount on rate' : 'Premium'],
            [-1 * (float) ($post['discount'] ?? 0), 'Discount'],
        ];

        $ids = [];
        foreach ($parts as [$value, $label]) {
            $id = self::journal($purchaseFixingId, $post, fn () => self::account((int) $post['branch']), $value, 'Fixing & Premium '.$number.' — '.$label, $userid);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * One journal of a voucher between its party and a P&L account, or null for a 0. $value is the
     * base-currency figure, signed so that positive = a cost on a Buy (Dr the account, Cr the
     * supplier) and an income on a Sell (Dr the customer, Cr the account); negative posts the other
     * way round. In the voucher's currency at its exchange rate, keyed by purchase_fixing_id so it
     * follows every save of the voucher and goes with its delete (drop()). Shared with the stone
     * value's journal (App\Support\PurchaseFixingStone).
     *
     * @param  array  $post  PurchasefixingController::readPost() output
     * @param  callable(): int  $account  the account, only made (first use) when there is something to post
     */
    public static function journal(int $purchaseFixingId, array $post, callable $account, float $value, string $memo, int $userid): ?int
    {
        $amount = abs(PurchaseFixingPosting::documentAmount($value, $post['exchangerate']));
        if ($amount < 0.0000001) {
            return null;
        }

        $account = $account();
        $party = (int) $post['party'];
        // Buy with a cost (or Sell with an income to give back): Dr the account, Cr the party
        $debitAccount = PurchaseFixingHedge::isSell($post['position'] ?? null) === ($value < 0);

        return (int) DB::table('tbl_journal')->insertGetId([
            'date' => $post['date'],
            'from_account' => $debitAccount ? $party : $account,
            'from_party' => $debitAccount ? 1 : 0,
            'to_account' => $debitAccount ? $account : $party,
            'to_party' => $debitAccount ? 0 : 1,
            'currency' => $post['currency'],
            'exchangerate' => $post['exchangerate'],
            'memo' => $memo,
            'amount' => $amount,
            'creator' => $userid,
            'editor' => 0,
            'created_at' => now(),
            'branch' => $post['branch'],
            'purchase_fixing_id' => $purchaseFixingId,
        ]);
    }

    /** Drop the voucher's premium / discount / stone value journals (every save re-posts them; its delete removes them). */
    public static function drop(int $purchaseFixingId): void
    {
        DB::table('tbl_journal')->where('purchase_fixing_id', $purchaseFixingId)->delete();
    }

    /** The branch's Premium & Discount account, made (Other Income, base currency) when missing. */
    public static function account(int $branch): int
    {
        $id = DB::table('tbl_account')->where('branch', $branch)->where('type', self::ACCOUNT_TYPE)
            ->where('name', self::ACCOUNT_NAME)->orderBy('id')->value('id');

        return $id !== null ? (int) $id : (int) DB::table('tbl_account')->insertGetId([
            'name' => self::ACCOUNT_NAME,
            'type' => self::ACCOUNT_TYPE,
            'parentcategory' => self::ACCOUNT_TYPE,
            'description' => 'Premium (and discount) on Fixing & Premium vouchers: a cost when we buy, an income when we sell.',
            'currency' => 1,
            'branch' => $branch,
            'opening_edit_date' => date('Y-m-d'),
            'opening_editor' => 0,
            'currency_opening_balance' => 0,
        ]);
    }

    /** The voucher a journal row (any row id of the entry) was posted by, or null for an ordinary journal. */
    public static function voucherOfJournal(int|string|null $journalId): ?int
    {
        $voucher = (int) DB::table('tbl_journal')->where('id', (int) $journalId)->value('purchase_fixing_id');

        return $voucher > 0 ? $voucher : null;
    }

    /** The printed number of a voucher (PFS-/SFS-), by id. */
    public static function voucherNumber(int $purchaseFixingId): string
    {
        $row = DB::table('tbl_purchase_fixing')->where('id', $purchaseFixingId)->first(['id', 'position']);

        return $row ? PurchaseFixing::numberOf($row) : PurchaseFixing::number($purchaseFixingId);
    }

    /** Why a premium journal is not edited or deleted from the Journals pages. */
    public static function lockMessage(int $purchaseFixingId): string
    {
        return 'This journal is the premium, discount or stone value of Fixing & Premium '.self::voucherNumber($purchaseFixingId)
            .': it changes only with that voucher (edit or delete the voucher instead).';
    }

    /** Short badge text for the lists. */
    public static function lockBadge(int $purchaseFixingId): string
    {
        return 'Posted by '.self::voucherNumber($purchaseFixingId);
    }

    /** The Classic or the panel view page of the voucher. */
    public static function voucherUrl(int $purchaseFixingId, bool $panel = false): string
    {
        return $panel
            ? route('filament.admin.resources.purchase-fixings.view', ['record' => $purchaseFixingId])
            : url('/viewpurchasefixing?id='.$purchaseFixingId);
    }
}
