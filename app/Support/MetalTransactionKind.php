<?php

namespace App\Support;

/**
 * The two kinds of metal transaction (tbl_transaction_metal_main), told apart by `to_party`:
 *  - normal: the company pays / receives metal to / from one party (type 1 = Pay, 2 = Receive, to_party = 0);
 *  - p2p:    metal goes from one party to another (From Party -> To Party), no Pay / Receive asked.
 *
 * Party balances and the party statement mirror `type` for the to_party side (helpers.php fetchpartbal),
 * so with type 2 the metal goes party -> to_party and with type 1 to_party -> party. A new P2P is stored
 * as type 2 (party = From, to_party = To); an edited one keeps the orientation it was stored with.
 *
 * A P2P never moves the branch's non-barcoded stock: the metal never passes through the company, and the
 * stock reports and FIFO only count to_party = 0 (helpers.php, Fifo\NonBarcodeMovements).
 */
final class MetalTransactionKind
{
    public const NORMAL = 'normal';

    public const P2P = 'p2p';

    public const OPTIONS = [self::NORMAL => 'Normal', self::P2P => 'P2P (Party to Party)'];

    /** Kind of a stored header / line (object or array with `to_party`). */
    public static function of(object|array $row): string
    {
        $toParty = is_array($row) ? ($row['to_party'] ?? 0) : ($row->to_party ?? 0);

        return (int) $toParty !== 0 ? self::P2P : self::NORMAL;
    }

    /** Kind asked for by a ?kind= query / form input: anything but "p2p" is a normal transaction. */
    public static function requested(mixed $kind): string
    {
        return $kind === self::P2P ? self::P2P : self::NORMAL;
    }

    /** @return array{0: int, 1: int} [from, to] of a P2P with the stored type / party / to_party. */
    public static function fromTo(int $type, int $party, int $toParty): array
    {
        return $type === 1 ? [$toParty, $party] : [$party, $toParty];
    }

    /** @return array{0: int, 1: int} [party, 0] of a stored normal transaction, [from, to] of a stored P2P. */
    public static function partiesOf(object|array $row): array
    {
        $row = (object) $row;

        return self::of($row) === self::P2P
            ? self::fromTo((int) $row->type, (int) $row->party, (int) $row->to_party)
            : [(int) $row->party, 0];
    }

    /** @return array{type: int, party: int, to_party: int} stored columns of a P2P From -> To, oriented for $keepType. */
    public static function p2pColumns(int $from, int $to, int $keepType = 2): array
    {
        return $keepType === 1
            ? ['type' => 1, 'party' => $to, 'to_party' => $from]
            : ['type' => 2, 'party' => $from, 'to_party' => $to];
    }

    /** Only a normal transaction (to_party = 0) moves the branch's non-barcoded stock. */
    public static function movesStock(int|string|null $toParty): bool
    {
        return (int) $toParty === 0;
    }
}
