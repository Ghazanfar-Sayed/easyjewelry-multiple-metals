<?php

namespace App\Support;

use App\Filament\Resources\FixMetals\FixMetalResource;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * What the print of a hedged Unfix bill / invoice says the party is credited / debited, so it matches
 * the party ledger (App\Services\PartyBalanceService) instead of printing the plain Unfix figures.
 *
 * A hedged Unfix document (HedgeFixing::raises()) posts its total making to the party in money and its
 * pure grams in metal, and the fixing(s) it raised (tbl_fix_metal.bill_id / invoice_id) turn those grams
 * into money at the document's rate. Party money = totalmaking + every fixing amount, party metal =
 * totalpweight − every fixing's grams (0 when the whole document is hedged), each fixing counted in the
 * direction the ledger counts it (a fixing saved the wrong way round, see ej:hedge-audit, counts against).
 *
 * for() is null for anything else — a Fix document, an Unfix one without a hedge or without its fixing,
 * a return — and those print exactly as before.
 */
final class HedgePrint
{
    /** App\Support\Metal of the metal-type branches; absent on main, where a document has one fixing. */
    private const METAL = 'App\Support\Metal';

    /** @param  list<object>  $fixings  the tbl_fix_metal rows the document raised */
    private function __construct(
        public readonly float $money,
        public readonly float $grams,
        public readonly array $fixings,
    ) {}

    /** $document = 'bill' or 'invoice'; $row = its tbl_bill / tbl_invoice row. */
    public static function for(string $document, ?object $row): ?self
    {
        if ($row === null || ! in_array($document, ['bill', 'invoice'], true) || ! isset($row->id)) {
            return null;
        }

        $type = $row->{$document.'type'} ?? null;
        $hedge = $row->{HedgeFixing::COLUMNS[$document]} ?? null;
        if (! HedgeFixing::raises($type, $hedge)) {
            return null;
        }

        $fixings = DB::table('tbl_fix_metal')->where($document.'_id', (int) $row->id)->orderBy('id')
            ->get()->all();
        if ($fixings === []) {
            return null;
        }

        $money = (float) ($row->totalmaking ?? 0);
        $grams = (float) ($row->totalpweight ?? 0);
        foreach ($fixings as $fixing) {
            $sign = (int) $fixing->type === HedgeFixing::type($document) ? 1 : -1;
            $money += $sign * (float) $fixing->amount;
            $grams -= $sign * (float) $fixing->pweight;
        }

        $weight = (int) cfg('weight_accuracy');
        $grams = round($grams, $weight);

        return new self(round($money, (int) cfg('amount_accuracy')), $grams == 0.0 ? 0.0 : $grams, $fixings);
    }

    /** "Purchase Voucher Unfix — Hedged" (each part translated). */
    public function typeLabel(string $typeuf): string
    {
        return pt($typeuf).' — '.pt('Hedged');
    }

    /**
     * "Hedged at $ 4,232.92/Oz, AED 500.00/g (Fixing #6)", one clause per fixing, as escaped HTML.
     * $links: 'classic' or 'panel' links the fixing number to that UI's fixing page (on paper it is
     * plain text: the link inherits the colour and has no underline); null prints plain text.
     */
    public function rateHtml(?string $links = null): string
    {
        $amount = (int) cfg('amount_accuracy');
        $parts = [];
        foreach ($this->fixings as $fixing) {
            $number = e(pt('Fixing #').$fixing->id);
            $url = $links === null ? null : self::fixingUrl((int) $fixing->id, $links);
            if ($url !== null) {
                $number = '<a href="'.e($url).'" style="color:inherit;text-decoration:none">'.$number.'</a>';
            }

            // a document of several metals raises one fixing per metal (metal types, DocumentFixing): name it
            $metal = count($this->fixings) > 1 && isset($fixing->metal_type_id) && class_exists(self::METAL)
                ? e((self::METAL)::label($fixing->metal_type_id)).' ' : '';

            $parts[] = $metal.e(pt('Hedged at').' $ '.number_format((float) $fixing->metalozrate, $amount).'/'.pt('Oz').', '
                .pt('AED').' '.number_format(PrintGoldRate::gram($fixing), $amount).'/'.pt('g').' (').$number.')';
        }

        return implode('; ', $parts);
    }

    private static function fixingUrl(int $id, string $ui): ?string
    {
        try {
            return $ui === 'panel'
                ? FixMetalResource::getUrl('view', ['record' => $id])
                : route('viewfixing', ['id' => $id]);
        } catch (Throwable) {
            return null;
        }
    }
}
