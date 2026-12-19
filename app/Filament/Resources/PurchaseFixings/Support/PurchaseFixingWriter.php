<?php

namespace App\Filament\Resources\PurchaseFixings\Support;

use App\Filament\Support\TransactionMath;
use App\Http\Controllers\Pages\PurchasefixingController;
use App\Models\PurchaseFixing;
use App\Models\PurchaseFixingNumber;
use App\Support\DocumentMetal;
use App\Support\Metal;
use App\Support\PurchaseFixingHedge;
use App\Support\PurchaseFixingMath;
use App\Support\WeightUom;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The database writes of the Purchase Fixing voucher, fed from the Filament form state — the
 * panel copy of PurchasefixingController / EditpurchasefixingController, like BillWriter is the
 * panel copy of the bill controllers. Call inside a transaction. create() / update() also record
 * the "Added" / "Edited" audit event, and raise / replace the voucher's tbl_fix_metal row when
 * its Fixing Type is Hedge (App\Support\PurchaseFixingHedge).
 *
 * normalize() recomputes every stored figure server-side (App\Support\PurchaseFixingMath) — the
 * form's live-calculated fields are never trusted. payments[] rows ({method, bank_account, amount})
 * write tbl_transaction_currency rows linked by purchasefixingidpaid; the header's cash_payment /
 * other_payment are their sums (Cash = method 1, everything else = Other).
 */
final class PurchaseFixingWriter
{
    /**
     * Server-side recomputation of every stored figure from the form state. Returns the data with
     * the computed fields set the way tbl_purchase_fixing stores them.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data, string $operation): array
    {
        $post = self::post($data);

        // a voucher is for one metal the branch trades (App\Support\DocumentMetal)
        if (! DocumentMetal::isValid($post['branch'], $post['metal'])) {
            throw ValidationException::withMessages(['data.metal_type_id' => 'This branch does not trade the metal chosen for this Fixing & Premium voucher. Please choose the metal again.']);
        }

        // the UOMs must be weight units: pieces have no gram conversion (App\Support\WeightUom)
        foreach ([$post['rate_uom'], $post['premium_uom']] as $uom) {
            if (! WeightUom::convertsToGrams($uom)) {
                throw ValidationException::withMessages(['data.rate_uom' => 'The rate unit '.$uom.' has no gram conversion. Choose OZ, GMS, KG, TTB or CT.']);
            }
        }

        if ($post['party'] <= 0) {
            throw ValidationException::withMessages(['data.party' => 'Choose the supplier.']);
        }
        if ($post['weight'] <= 0) {
            throw ValidationException::withMessages(['data.gross_weight' => 'The gross weight must be above 0.']);
        }
        foreach (['metal_rate_exch', 'premium_exch', 'exchangerate'] as $key) {
            if ($post[$key] <= 0) {
                throw ValidationException::withMessages(['data.'.$key => 'The exchange rate must be above 0.']);
            }
        }
        if (($stoneError = PurchasefixingController::stoneError($post)) !== null) {
            throw ValidationException::withMessages(['data.stone_weight' => $stoneError]);
        }

        $computed = PurchasefixingController::compute($post);

        // the form's live-calculated fields are replaced by the server's, always
        return array_merge($data, $computed, [
            'date' => $post['date'],
            'reference_date' => $post['reference_date'],
            'due_date' => $post['due_date'],
            'cash_payment' => $post['cash_payment'],
            'other_payment' => $post['other_payment'],
            '_post' => $post,
        ]);
    }

    /**
     * Enter Purchase Fixing: insert tbl_purchase_fixing with the next branch number
     * (PurchaseFixingNumber::take() under its lock), the payments and — Fixing Type = Hedge — the
     * voucher's tbl_fix_metal row.
     */
    public static function create(array $data, int $userId): int
    {
        $post = $data['_post'];
        $computed = PurchasefixingController::compute($post);

        $id = PurchaseFixingNumber::take($post['branch']);

        DB::table('tbl_purchase_fixing')->insert(PurchasefixingController::row($id, $post, $computed, $userId));
        self::insertPayments($id, $data, $post, $userId);
        PurchaseFixingHedge::raise($id, $post, $computed, $userId);

        recordPurchaseFixingAudit($id, 'Added', $userId);

        return $id;
    }

    /**
     * Edit Purchase Fixing: the payments are deleted and re-inserted under new ids, the fixing too
     * (App\Support\PurchaseFixingHedge::replace()).
     */
    public static function update(int $id, array $data, int $userId): int
    {
        $post = $data['_post'];
        $computed = PurchasefixingController::compute($post);

        $before = capturePurchaseFixingState($id);

        DB::table('tbl_purchase_fixing')->where('id', $id)->update(PurchasefixingController::row($id, $post, $computed, $userId));
        DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $id)->delete();
        self::insertPayments($id, $data, $post, $userId);
        PurchaseFixingHedge::replace($id, $post, $computed, $userId);

        recordPurchaseFixingAudit($id, 'Edited', $userId, $before);

        return $id;
    }

    /** Edit page prefill: the voucher's payments ({method, bank_account, amount}). */
    public static function load(int $id): array
    {
        return [
            'payments' => DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $id)->orderBy('id')->get()
                ->map(fn ($p) => ['method' => (int) $p->method, 'bank_account' => (int) $p->bank_account, 'amount' => (float) $p->amount])
                ->all(),
        ];
    }

    /**
     * The form state in the shape PurchasefixingController::readPost() produces (the Classic
     * naming: metal, weight, ...), so both UIs compute the same figures.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function post(array $data): array
    {
        $num = fn (string $key) => TransactionMath::num($data[$key] ?? 0);

        $gross = $num('gross_weight');
        $stoneWeight = $num('stone_weight');
        $netWeight = PurchaseFixingMath::netWeight($gross, $stoneWeight);
        $payments = array_values(array_filter((array) ($data['payments'] ?? []), 'is_array'));
        $cash = 0.0;
        $other = 0.0;
        foreach ($payments as $payment) {
            if ((int) ($payment['method'] ?? 0) === 1) {
                $cash += TransactionMath::num($payment['amount'] ?? 0);
            } else {
                $other += TransactionMath::num($payment['amount'] ?? 0);
            }
        }

        return [
            'branch' => (int) ($data['branch'] ?? 0),
            'number' => null,
            'reference_number' => trim((string) ($data['reference_number'] ?? '')) ?: null,
            'date' => (string) todbdate((string) ($data['date'] ?? ''), date('Y-m-d')),
            'reference_date' => todbdate((string) ($data['reference_date'] ?? '')),
            'terms_of_payment' => trim((string) ($data['terms_of_payment'] ?? '')) ?: null,
            'due_date' => todbdate((string) ($data['due_date'] ?? '')),
            'party' => (int) ($data['party'] ?? 0),
            'currency' => (int) ($data['currency'] ?? 0),
            'exchangerate' => $num('exchangerate'),
            'fixing_type' => (int) ($data['fixing_type'] ?? 0) === PurchaseFixing::TYPE_HEDGE ? PurchaseFixing::TYPE_HEDGE : PurchaseFixing::TYPE_NORMAL,
            // the Buy / Sell direction of the voucher, like a normal fixing transaction
            'position' => (int) ($data['position'] ?? 0) === PurchaseFixing::POSITION_SELL ? PurchaseFixing::POSITION_SELL : PurchaseFixing::POSITION_BUY,
            'metal' => Metal::normalise($data['metal_type_id'] ?? null),
            'weight' => $gross,
            // stones come off the gross weight; Actual Pure Wt. left empty is the net (metal) weight
            'stone_weight' => $stoneWeight,
            'net_weight' => $netWeight,
            'stone_rate' => $num('stone_rate'),
            'pure_weight' => filled($data['pure_weight'] ?? null) ? $num('pure_weight') : $netWeight,
            'rate_uom' => strtoupper((string) ($data['rate_uom'] ?? 'OZ')),
            'rate_currency' => (int) ($data['rate_currency'] ?? 0),
            'metal_rate' => $num('metal_rate'),
            'metal_rate_exch' => $num('metal_rate_exch'),
            'premium_uom' => strtoupper((string) ($data['premium_uom'] ?? 'OZ')),
            'premium_currency' => (int) ($data['premium_currency'] ?? 0),
            'premium_rate' => $num('premium_rate'),
            'premium_exch' => $num('premium_exch'),
            'rounding' => $num('rounding'),
            'discount' => $num('discount'),
            'additional_charges' => $num('additional_charges'),
            'cash_payment' => $cash,
            'other_payment' => $other,
            'memo' => trim((string) ($data['memo'] ?? '')) ?: null,
        ];
    }

    /**
     * The payments of a voucher as currency transactions (enterbill's pattern: memo and
     * transactionrefnumber "Paid Fixing & Premium #N", linked by purchasefixingidpaid). A Buy
     * voucher's payments are Pay (type 1), a Sell voucher's are Receive (type 2).
     *
     * @param  array  $post  post() output
     */
    private static function insertPayments(int $id, array $data, array $post, int $userId): void
    {
        $type = (int) ($post['position'] ?? PurchaseFixing::POSITION_BUY) === PurchaseFixing::POSITION_SELL ? 2 : 1;
        $memo = ($type === 2 ? 'Received' : 'Paid').' Fixing & Premium #'.$id;

        foreach (array_values(array_filter((array) ($data['payments'] ?? []), 'is_array')) as $payment) {
            $amount = TransactionMath::num($payment['amount'] ?? 0);
            if ($amount <= 0) {
                continue;
            }

            DB::table('tbl_transaction_currency')->insert([
                'type' => $type,
                'method' => (int) ($payment['method'] ?? 0),
                'date' => $post['date'],
                'party' => $post['party'],
                'currency' => $post['currency'],
                'memo' => $memo,
                'transactionrefnumber' => $memo,
                'bank_account' => (int) ($payment['bank_account'] ?? 0),
                'amount' => $amount,
                'purchasefixingidpaid' => $id,
                'creator' => $userId,
                'branch' => $post['branch'],
            ]);
        }
    }
}
