<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The two kinds of currency transaction (tbl_transaction_currency), told apart by `to_party`
 * (modelled on App\Support\MetalTransactionKind):
 *  - normal: the company pays / receives money to / from one party through a bank / cash account
 *            (type 1 = Pay, 2 = Receive, to_party = 0, to_amount NULL);
 *  - p2p:    money goes from one party to another (From Party -> To Party) on the company's behalf,
 *            no Pay / Receive, no method / bank / cheque / invoice-bill allocation.
 *
 * A P2P is stored as type 2 (Receive) with party = From, to_party = To, the same orientation as a
 * metal P2P: for the From party it counts like a Receive of `amount` (in `currency`, the From
 * party's currency), for the To party like a Pay of `to_amount` (in the To party's currency). The
 * two currencies may differ: to_amount = amount x rate, stored so balances never re-round.
 * `exchangerate` keeps the From currency's rate of the day (App\Support\PaymentRate).
 *
 * A P2P never touches a bank or cash account (bank_account = 0, method = 0): account balances,
 * bank reports and the cash flow ignore it; on the Trial Balance it is Dr To / Cr From, a
 * base-currency difference going to Exchange Difference.
 */
final class CurrencyTransactionKind
{
    public const NORMAL = 'normal';

    public const P2P = 'p2p';

    public const OPTIONS = [self::NORMAL => 'Normal', self::P2P => 'P2P (Party to Party)'];

    /** The `type` a P2P is stored with (Receive for the From party, mirrored as Pay for the To party). */
    public const P2P_TYPE = 2;

    /** Kind of a stored row (object or array with `to_party`). */
    public static function of(object|array $row): string
    {
        $toParty = is_array($row) ? ($row['to_party'] ?? 0) : ($row->to_party ?? 0);

        return (int) $toParty !== 0 ? self::P2P : self::NORMAL;
    }

    public static function isP2p(object|array $row): bool
    {
        return self::of($row) === self::P2P;
    }

    /** Kind asked for by a ?kind= query / form input: anything but "p2p" is a normal transaction. */
    public static function requested(mixed $kind): string
    {
        return $kind === self::P2P ? self::P2P : self::NORMAL;
    }

    /** @return array{0: int, 1: int} [party, 0] of a normal transaction, [from, to] of a P2P. */
    public static function partiesOf(object|array $row): array
    {
        $row = (object) $row;

        return [(int) ($row->party ?? 0), self::isP2p($row) ? (int) $row->to_party : 0];
    }

    /** What the To party is credited with, in its own currency (`amount` when none was stored). */
    public static function toAmountOf(object|array $row): float
    {
        $row = (object) $row;

        return (float) ($row->to_amount ?? $row->amount ?? 0);
    }

    /** The To amount of a P2P: amount x rate, at $decimals. */
    public static function toAmount(float $amount, float $rate, int $decimals = 2): float
    {
        return round($amount * $rate, $decimals);
    }

    /** A party's currency (tbl_party.currency); 1 (base) when it has none. */
    public static function partyCurrency(int|string|null $party): int
    {
        $currency = (int) DB::table('tbl_party')->where('id', (int) $party)->value('currency');

        return $currency > 0 ? $currency : 1;
    }

    /** Why a P2P From -> To cannot be saved, or null. */
    public static function error(int|string|null $from, int|string|null $to, mixed $amount = null, mixed $toAmount = null): ?string
    {
        if ((int) $from <= 0 || (int) $to <= 0) {
            return 'Please choose the From party and the To party.';
        }
        if ((int) $from === (int) $to) {
            return 'The From party and the To party must be different.';
        }
        if ($amount !== null && ! ((float) $amount > 0)) {
            return 'The amount must be above 0.';
        }
        if ($toAmount !== null && ! ((float) $toAmount > 0)) {
            return 'The To amount must be above 0.';
        }

        return null;
    }

    /**
     * Stored columns of a P2P From -> To: the parties, the To amount, and everything a P2P does not
     * have (method, bank, cheque, allocations) cleared.
     *
     * @return array<string, int|float|string>
     */
    public static function p2pColumns(int $from, int $to, float $toAmount): array
    {
        return [
            'type' => self::P2P_TYPE,
            'party' => $from,
            'to_party' => $to,
            'to_amount' => $toAmount,
            'method' => 0,
            'bank_account' => 0,
            'chequenumber' => '',
            'chequedate' => '1970-01-01',
            'invoiceidpaid' => 0,
            'billidpaid' => 0,
            'schemedetailsidpaid' => 0,
            'closeschemedetailsidpaid' => 0,
            'invoiceidpaidvat' => 0,
            'billidpaidvat' => 0,
            'layawayidpaid' => 0,
        ];
    }

    /** @return array{to_party: int, to_amount: null} the P2P columns of a normal transaction. */
    public static function normalColumns(): array
    {
        return ['to_party' => 0, 'to_amount' => null];
    }

    /** Only a normal transaction (to_party = 0) moves money in a bank / cash account. */
    public static function movesCash(int|string|null $toParty): bool
    {
        return (int) $toParty === 0;
    }
}
