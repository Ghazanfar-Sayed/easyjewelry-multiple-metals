<?php

namespace App\Support;

use App\Exceptions\SupplierCreditException;
use App\Filament\Support\InvoiceMath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PORT-ERA ADDITION: a purchase bill paid, fully or partly, with supplier credit — QuickBooks "Pay
 * Bills > Set Credits / Apply credits". The credit is money the supplier already owes us: an advance
 * we paid, a purchase return, an overpayment, an opening balance in our favour — whatever makes the
 * supplier's money balance (fetchpartbals()[2]) positive.
 *
 * How it is recorded: tbl_bill.supplier_credit, the part of the bill settled from that credit. It is
 * an allocation, not a payment: no tbl_transaction_currency row is written, so cash, bank, the party
 * balance, the party statement, the Trial Balance / General Ledger, the VAT reports and the FTA Audit
 * File do not change (the credit was already in the supplier's balance; the bill already took its
 * amount off it). Deleting the bill, or saving it with less credit, gives the credit back.
 *
 * Credit available to a bill (available()):
 *   - the supplier's money balance over every date, without this bill's own effect (its amount, its
 *     hedge row and its payment rows), when that is in our favour. A bill can never take credit that
 *     another bill's amount has already netted off: the sum of the credit applied stays within the
 *     credit the supplier ever had (balance + what is still open on its bills >= 0);
 *   - a saved bill may keep the credit it already used as long as that still holds (the other bills
 *     of the supplier may have been settled out of the same credit after it).
 * Only the bill's supplier, of the bill's branch (a party of another branch keeps its credit there)
 * and in the supplier's currency can use it, and never more than the bill still owes after its
 * payment rows. Gold / metal balances are not credit here: this is money only.
 */
final class SupplierCredit
{
    /** "Every date" for the balance: future-dated documents count too, so no credit is used twice. */
    private const ALL_DATES = '9999-12-31';

    /**
     * The money a bill owes its supplier — the most supplier credit can settle: Fix = total, Unfix = total
     * making, Unfix + Hedge = total like Fix (the hedge's Buy fixing prices the gold, so the supplier is
     * owed metal value + making + VAT: App\Support\HedgeFixing), Fix + Hedge = total less the metal value
     * (its Sell fixing books the metal back: the supplier is owed the grams and the rest in money).
     */
    public static function billAmount(object $bill): float
    {
        return self::amountOf((int) ($bill->billtype ?? 0), (float) ($bill->total ?? 0), (float) ($bill->totalmaking ?? 0), $bill->billhedgetype ?? null,
            (float) ($bill->subtotal ?? 0) - (float) ($bill->subtotalmaking ?? 0));
    }

    /**
     * The money of a bill being entered: Fix = total, Unfix = total making, Unfix + Hedge = total,
     * Fix + Hedge = total − $metalValue (the bill's subtotal − making, its Sell fixing's amount).
     */
    public static function amountOf(int $billtype, float $total, float $totalmaking, mixed $billhedgetype = null, float $metalValue = 0.0): float
    {
        if ($billtype === HedgeFixing::FIX && HedgeFixing::raises($billtype, $billhedgetype)) {
            return self::round(max(0.0, $total - $metalValue));
        }

        return self::round($billtype === 1 && ! HedgeFixing::raises($billtype, $billhedgetype) ? $totalmaking : $total);
    }

    /** Paid on a saved bill with payment rows (cash, card, Zelle, cheque, bank wire). */
    public static function paidByPayments(int $billId): float
    {
        return self::round((float) DB::table('tbl_transaction_currency')
            ->where(fn ($q) => $q->where('billidpaid', $billId)->orWhere('billidpaidvat', $billId))
            ->sum('amount'));
    }

    /**
     * Amount, payments, supplier credit, what is still unpaid and the status of a saved bill.
     *
     * @return array{amount: float, payments: float, credit: float, unpaid: float, status: string}
     */
    public static function summary(object $bill): array
    {
        $amount = self::billAmount($bill);
        $payments = self::paidByPayments((int) $bill->id);
        $credit = self::round((float) ($bill->supplier_credit ?? 0));
        $unpaid = self::round(max(0.0, $amount - $payments - $credit));

        $status = match (true) {
            $unpaid <= self::tolerance() => $credit > 0 ? ($payments > 0 ? 'Paid (part by supplier credit)' : 'Paid by supplier credit') : 'Paid',
            $credit > 0 || $payments > 0 => $credit > 0 ? 'Part-paid (supplier credit)' : 'Part-paid',
            default => 'Unpaid',
        };

        return ['amount' => $amount, 'payments' => $payments, 'credit' => $credit, 'unpaid' => $unpaid, 'status' => $status];
    }

    /**
     * The supplier credit $party has for a bill: a new one ($billId null) or saved bill $billId.
     */
    public static function available(int $party, ?int $billId = null): float
    {
        if ($party <= 0) {
            return 0.0;
        }

        $bill = $billId ? DB::table('tbl_bill')->where('id', $billId)->first() : null;
        $own = $bill !== null && (int) $bill->party === $party;

        $withoutBill = self::balance($party) - ($own ? self::billEffect($bill) : 0.0);
        $available = max(0.0, $withoutBill);

        if ($own && (float) $bill->supplier_credit > 0) {
            // the credit this bill already used, as long as the supplier's credit still covers it
            $keep = min((float) $bill->supplier_credit, $withoutBill + self::openOnOtherBills($party, (int) $bill->id));
            $available = max($available, $keep);
        }

        return self::round($available);
    }

    /**
     * Why $amount of supplier credit cannot settle this bill, or null.
     *
     * @param  float  $billAmount  the bill's money (amountOf())
     * @param  float  $paid  its payment rows
     * @param  mixed  $creditParty  the supplier whose credit the page showed (classic pages), null = not posted
     */
    public static function error(int $party, int $branch, int $currency, float $amount, float $billAmount, float $paid, ?int $billId = null, mixed $creditParty = null): ?string
    {
        $amount = self::round($amount);
        if ($amount < 0) {
            return 'The supplier credit applied cannot be negative.';
        }
        if ($amount <= self::tolerance()) {
            return null;
        }

        $row = DB::table('tbl_party')->where('id', $party)->first();
        if ($row === null) {
            return 'Choose the supplier before applying supplier credit.';
        }
        $name = trim((string) $row->party_name);

        if ($creditParty !== null && $creditParty !== '' && (int) $creditParty !== $party) {
            return 'The credit shown on the page belonged to another supplier ('.trim((string) fetchpartyname((int) $creditParty)).'). '
                .$name.' has its own credit: choose the supplier again and apply its credit.';
        }
        if ((int) $row->branch > 0 && $branch > 0 && (int) $row->branch !== $branch) {
            return 'The credit of '.$name.' belongs to branch '.fetchbranchname((int) $row->branch).': a bill of branch '.fetchbranchname($branch).' cannot use it.';
        }
        if ((int) $row->currency > 0 && $currency > 0 && (int) $row->currency !== $currency) {
            return 'The credit of '.$name.' is in '.fetchcurrencyabb((int) $row->currency).': a bill in '.fetchcurrencyabb($currency).' cannot use it.';
        }

        $available = self::available($party, $billId);
        if ($amount > $available + self::tolerance()) {
            return 'Only '.self::fmt($available).' '.fetchcurrencyabb((int) $row->currency).' of credit is available from '.$name
                .': '.self::fmt($amount).' cannot be applied to this bill.';
        }

        $unpaid = self::round(max(0.0, $billAmount - $paid));
        if ($amount > $unpaid + self::tolerance()) {
            return 'The bill has only '.self::fmt($unpaid).' left to pay after its payments: apply at most that much supplier credit (not '.self::fmt($amount).').';
        }

        return null;
    }

    /**
     * error() inside the saving transaction, with the supplier row locked so two bills saved at the
     * same moment cannot both take the same credit.
     *
     * @throws SupplierCreditException
     */
    public static function guard(int $party, int $branch, int $currency, float $amount, float $billAmount, float $paid, ?int $billId = null, mixed $creditParty = null): void
    {
        if (self::round($amount) > 0) {
            DB::table('tbl_party')->where('id', $party)->lockForUpdate()->value('id');
        }

        if (($error = self::error($party, $branch, $currency, $amount, $billAmount, $paid, $billId, $creditParty)) !== null) {
            throw new SupplierCreditException($error);
        }
    }

    /**
     * Apply $amount more of the supplier's credit to a saved bill (its view page — QuickBooks applies
     * credits to open bills in Pay Bills). Checked like a save and logged in the bill audit as an
     * edit; nothing but tbl_bill.supplier_credit changes. The caller guards the closing date.
     *
     * @throws SupplierCreditException
     */
    public static function applyToBill(int $billId, float $amount, int|string $userId): void
    {
        $amount = self::round($amount);
        if ($amount <= 0) {
            throw new SupplierCreditException('Enter the credit to apply (more than 0).');
        }

        DB::transaction(function () use ($billId, $amount, $userId) {
            $bill = DB::table('tbl_bill')->where('id', $billId)->lockForUpdate()->first();
            if ($bill === null) {
                throw new SupplierCreditException('Bill #'.$billId.' no longer exists.');
            }

            $before = captureBillState($billId);
            $credit = self::round((float) $bill->supplier_credit + $amount);

            self::guard((int) $bill->party, (int) $bill->branch, (int) $bill->currency, $credit, self::billAmount($bill), self::paidByPayments($billId), $billId);

            DB::table('tbl_bill')->where('id', $billId)->update(['supplier_credit' => $credit]);

            recordBillAudit($billId, 'Edited', $userId, $before);
        });
    }

    /**
     * The classic bill pages (enterbill, enterbill1, enterbillwholesale, editbill, editbillwholesale):
     * the posted `suppliercredit`, checked by guard() against the post after
     * ClassicDocumentInput::normalize() — the bill's money is its total (Fix, Unfix + Hedge), its total less the metal
     * value (Fix + Hedge) or the total making the controller works out (Unfix), its payments the posted payment rows, and `suppliercreditparty`
     * the supplier whose credit the page loaded. Call inside the saving transaction.
     *
     * @param  int  $branch  the bill's branch (the new bill's, or the stored one on an edit)
     * @return float the credit to store in tbl_bill.supplier_credit
     *
     * @throws SupplierCreditException
     */
    public static function guardClassic(Request $request, int $branch, float $totalmaking, ?int $billId = null): float
    {
        $amount = self::posted($request->input('suppliercredit', 0));
        if ($amount === null) {
            throw new SupplierCreditException('"'.$request->input('suppliercredit').'" is not a number (supplier credit).');
        }

        $paid = array_sum(array_map(fn ($v) => InvoiceMath::num($v), array_values((array) $request->input('paymentamount', []))));
        $billAmount = self::amountOf((int) $request->input('billtype'), InvoiceMath::num($request->input('totalamountshow', 0)), $totalmaking, $request->input('billhedgetype'),
            InvoiceMath::num($request->input('subtotalamountshow', 0)) - array_sum(array_map(fn ($v) => InvoiceMath::num($v), array_values((array) $request->input('producttotalmaking', [])))));

        self::guard((int) $request->input('party'), $branch, (int) $request->input('currency'), $amount, $billAmount, $paid, $billId, $request->input('suppliercreditparty'));

        return $amount;
    }

    /** The posted amount of a classic page ("1,234.50"), or null when it is not a number. */
    public static function posted(mixed $value): ?float
    {
        return ClassicDocumentInput::isNumber($value) ? self::round(InvoiceMath::num($value)) : null;
    }

    public static function round(float $value): float
    {
        return round($value, InvoiceMath::amountAccuracy());
    }

    public static function fmt(float $value): string
    {
        return number_format($value, InvoiceMath::amountAccuracy());
    }

    private static function tolerance(): float
    {
        return 0.5 / (10 ** InvoiceMath::amountAccuracy());
    }

    /** The supplier's money balance over every date (positive = in our favour), as fetchpartbals() works it out. */
    private static function balance(int $party): float
    {
        return (float) (fetchpartbals([$party], self::ALL_DATES)[$party][2] ?? 0);
    }

    /** A saved bill's own effect on its supplier's money balance, signed like fetchpartbals(). */
    private static function billEffect(object $bill): float
    {
        $id = (int) $bill->id;

        $hedge = (float) DB::table('tbl_fix_metal')->where('bill_id', $id)
            ->selectRaw('coalesce(sum(case when type = 1 then amount when type = 0 then -amount else 0 end), 0) as v')->value('v');

        $payments = (float) DB::table('tbl_transaction_currency')
            ->where(fn ($q) => $q->where('billidpaid', $id)->orWhere('billidpaidvat', $id))
            ->selectRaw('coalesce(sum(case when type = 1 then amount when type = 2 then -amount else 0 end), 0) as v')->value('v');

        // the bill itself moves the balance by Fix total / Unfix total making (a hedged one too: its
        // fixing, counted above, adds the metal value — or takes it off a Fix one), not by billAmount()
        $document = (int) ($bill->billtype ?? 0) === 1 ? (float) ($bill->totalmaking ?? 0) : (float) ($bill->total ?? 0);

        return -$document + $hedge + $payments;
    }

    /** What is still open on the supplier's other bills (amount less payment rows and credit, never below 0). */
    private static function openOnOtherBills(int $party, int $exceptBill): float
    {
        $bills = DB::table('tbl_bill')->where('party', $party)->where('id', '!=', $exceptBill)
            ->get(['id', 'billtype', 'billhedgetype', 'total', 'totalmaking', 'subtotal', 'subtotalmaking', 'supplier_credit']);

        $paid = [];
        foreach ($bills->pluck('id')->chunk(1000) as $chunk) {
            foreach (['billidpaid', 'billidpaidvat'] as $column) {
                $sums = DB::table('tbl_transaction_currency')->whereIn($column, $chunk->all())
                    ->groupBy($column)->selectRaw($column.' as bill_id, sum(amount) as paid')->get();
                foreach ($sums as $sum) {
                    $paid[(int) $sum->bill_id] = ($paid[(int) $sum->bill_id] ?? 0.0) + (float) $sum->paid;
                }
            }
        }

        $open = 0.0;
        foreach ($bills as $bill) {
            $open += max(0.0, self::billAmount($bill) - ($paid[(int) $bill->id] ?? 0.0) - (float) $bill->supplier_credit);
        }

        return $open;
    }
}
