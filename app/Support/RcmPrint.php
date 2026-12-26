<?php

namespace App\Support;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use NumberFormatter;

/**
 * The RCM (Reverse Charge Mechanism) print of a sales invoice / purchase bill: ?format=rcm, the "RCM" button
 * next to Print and FTA in both UIs (user, 2026-12-26, after the Tax Invoice + Purchase Hedging sheets the
 * Dubai gold wholesalers print).
 *
 * Between two VAT registered dealers the gold itself is sold without VAT and the buyer accounts for it
 * (Cabinet Decision 127 of 2024); a making charge that is stated separately is a service and carries 5 %. So
 * the sheet splits every line into its Making Charges (*, VAT) and its Gold Value (**, RCM), sums them up in a
 * VAT Summary, prints the buyer's declarations and says what was entered in the party's account. A hedged
 * document has its hedging as page 2: "we have bought / sold … pure gms, fixed @ …".
 *
 * Only the print is new: every figure is the stored document's (TaxInvoice for the codes and VAT, HedgeFixing /
 * tbl_fix_metal for the hedging). That is why it is offered only where the document itself leaves the gold value
 * out of the VAT (problem()): a hedged or an Unfix document, or one with reverse-charge (RC) lines. A Fix
 * document W/O Hedge is taxed on its whole amount, and a sheet saying "RCM" over it would contradict its VAT.
 *
 *   Fix     the party is debited (invoice) / credited (bill) the whole total; its hedging, page 2, takes the
 *           metal value back for the pure grams: together the making + VAT in money and the metal in grams
 *   Unfix   the party's money is the making + VAT, its metal the pure grams: "Metal settled in grams (−)"
 *           takes the metal value off the total; a hedging fixes those grams on page 2
 *
 * One sheet for both UIs: resources/views/print/rcm.blade.php, rendered by the print and the Classic
 * controllers of the everyday print, behind the same permission, branch check, audit record and VOID stamp.
 */
final class RcmPrint
{
    /** ?format=rcm (TaxInvoice::FORMAT_PARAM) */
    public const FORMAT = 'rcm';

    public const LABEL = 'Print RCM format';

    public const TOOLTIP = 'Reverse charge layout: VAT on the making only, gold value under RCM, VAT summary, declaration and the hedging as page 2.';

    /** kind => [lines table, link column, type, hedge, tax column, reference column] */
    private const KINDS = [
        'invoice' => ['tbl_invoice_details', 'invoice_id', 'invoicetype', 'invoicehedgetype', 'invoicetax', 'invoicerefnumber'],
        'bill' => ['tbl_bill_details', 'bill_id', 'billtype', 'billhedgetype', 'billtax', 'billrefnumber'],
    ];

    /** Codes whose gold is not under the reverse charge: zero rated, exempt, out of scope, intra-GCC. */
    private const NOT_CHARGED = ['ZR', 'EX', 'OS', 'IG'];

    /** currency abbreviation => [in words, its hundredth in words] */
    private const CURRENCY_WORDS = ['AED' => ['UAE Dirhams', 'Fils'], 'USD' => ['US Dollars', 'Cents']];

    public static function requested(): bool
    {
        return request()->query(TaxInvoice::FORMAT_PARAM) === self::FORMAT;
    }

    /** $url with format=rcm added: the RCM print of the same document. */
    public static function url(string $url): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').TaxInvoice::FORMAT_PARAM.'='.self::FORMAT;
    }

    /** Whether the RCM button shows at all (it may still be greyed out: problem()). */
    public static function offered(string $kind, object $document): bool
    {
        return PrintLocale::vat() && ! ($kind === 'invoice' && DebitNote::isDebitNote(self::row($document)));
    }

    /** Why this document has no RCM print, or null when it has one. */
    public static function problem(string $kind, object $document): ?string
    {
        $document = self::row($document);
        [, , $type, $hedge, $tax] = self::KINDS[$kind];

        if (! PrintLocale::vat()) {
            return 'The RCM format is for UAE VAT only.';
        }
        if (! self::offered($kind, $document)) {
            return 'A debit note has its own print.';
        }

        $vat = (float) ($document->vat ?? 0);
        $wholeAmount = HedgeFixing::taxedOnSubtotal($document->{$type} ?? 2, $document->{$hedge} ?? null);
        // no VAT at all is zero rated unless the lines say RC; a voided document has no figures left, it keeps its sheet
        $noVat = abs($vat) < 0.005 && ($wholeAmount || ($document->voided_at ?? null) === null);
        if ((int) ($document->{$tax} ?? 1) === 2 || $noVat) {
            return TaxInvoice::hasReverseCharge($kind, $document) ? null
                : 'No line of this '.$kind.' is under the reverse charge (tax code RC).';
        }
        if ($wholeAmount) {
            return 'Fix W/O Hedge charges VAT on the whole amount, the gold value included. The RCM format needs VAT on the making only: choose Hedge.';
        }
        // a hedged document saved before its VAT was on the making only (App\Support\HedgeFixing)
        if (HedgeFixing::raises($document->{$type} ?? null, $document->{$hedge} ?? null)
            && $vat > (float) ($document->subtotalmaking ?? 0) * (float) cfg('vat_rate', 5) / 100 + 1) {
            return 'The VAT of this '.$kind.' includes the gold value (an older entry). Open it and save it again first.';
        }

        return null;
    }

    /**
     * The sheet of a document the print controllers of both UIs have already checked (permission, branch) and
     * recorded; for a document without an RCM print it says why and links to the everyday one.
     */
    public static function view(string $kind, object $document, string $backUrl): View
    {
        $problem = self::problem($kind, $document);
        // a tax-free invoice has no everyday print
        $usual = ! ($kind === 'invoice' && (int) ($document->invoicetax ?? 1) === 2);

        return view('print.rcm', [
            'rcmProblem' => $problem,
            'backUrl' => $backUrl,
            'usualUrl' => $usual ? request()->fullUrlWithoutQuery([TaxInvoice::FORMAT_PARAM]) : null,
        ] + ($problem === null ? self::data($kind, $document) : []));
    }

    /**
     * Everything the sheet prints.
     *
     * @return array<string, mixed>
     */
    public static function data(string $kind, object $document): array
    {
        $document = self::row($document);
        [$table, $link, $typeColumn, $hedgeColumn, $taxColumn, $reference] = self::KINDS[$kind];

        $lines = DB::table($table)->where($link, (int) $document->id)->orderBy('id')->get();
        $party = DB::table('tbl_party')->where('id', (int) $document->party)->first();
        $branch = DB::table('tbl_branch')->where('id', (int) $document->branch)->first();
        $tax = TaxInvoice::for($kind, $document, $party, $branch, $lines);
        $fix = (int) $document->{$typeColumn} === HedgeFixing::FIX;
        $hedged = HedgeFixing::raises($document->{$typeColumn}, $document->{$hedgeColumn});
        $prefix = $kind === 'invoice' ? ($fix ? 'MSF' : 'MSU') : ($fix ? 'MPF' : 'MPU');
        $number = $tax->selfBilled ? TaxInvoice::selfBilledNumber($document) : $prefix.'-'.$document->id;

        // the VAT the party is charged, as the VAT return counts it: an Unfix document W/O Hedge may still carry the
        // VAT of its whole amount in its vat columns, but only the VAT on the making is posted (App\Support\MakingVat)
        $vat = (int) ($document->{$taxColumn} ?? 1) === 2 || HedgeFixing::taxedOnSubtotal($document->{$typeColumn}, $document->{$hedgeColumn})
            ? 0.0 : self::rounded(Stones::makingVat($document));
        $sheet = self::lines($document, $lines, $tax, $vat);
        $due = self::rounded($fix ? $document->total : $document->totalmaking);

        return [
            'kind' => $kind,
            'document' => $document,
            'party' => $party,
            'branch' => $branch,
            'tax' => $tax,
            'fix' => $fix,
            'number' => $number,
            'title' => $kind === 'bill' && ! $tax->selfBilled ? 'Purchase Bill' : $tax->title(),
            'copy' => $kind === 'bill' ? "Supplier's Copy" : "Customer's Copy",
            'mode' => ($fix ? 'Fix' : 'Unfix').' '.($hedged ? '+ Hedge' : 'W/O Hedge'),
            'metal' => self::metal($document),
            'rate' => self::rate($document),
            'reference' => trim((string) ($document->{$reference} ?? '')),
            'creditDays' => $kind === 'invoice' ? self::creditDays($document) : null,
            'person' => $kind === 'invoice'
                ? (string) DB::table('tbl_salesman')->where('id', (int) ($document->salesman ?? 0))->value('name')
                : (string) fetchusername((int) ($document->purchaser ?? 0)),
            'remarks' => trim((string) ($document->memo ?? '')),
            'due' => $due,
            // the money a Fix document rounds off, the metal value an Unfix one leaves in grams
            'rounding' => $fix ? self::rounded($due - $sheet['amount'] - $sheet['vat']) : 0.0,
            'inGrams' => $fix ? 0.0 : self::rounded($sheet['amount'] + $sheet['vat'] - $due),
            'entries' => self::entries($kind, $document, $due, $tax->currency),
            'hedgings' => $hedged ? self::hedgings($kind, $document, $number) : [],
            'warnings' => self::warnings($kind, $document, $party),
        ] + $sheet;
    }

    /**
     * What the reverse charge still needs, shown on the screen above the sheet and never printed: it is only
     * between VAT registered dealers, and the buyer has to give the declarations the sheet refers to.
     *
     * @return list<string>
     */
    public static function warnings(string $kind, object $document, ?object $party): array
    {
        $warnings = [];
        if (preg_match(TaxProfile::TRN_PATTERN, trim((string) cfg('trn'))) !== 1) {
            $warnings[] = 'Your company has no 15-digit TRN in Settings > General: the reverse charge is only between VAT registered dealers.';
        }

        $who = $kind === 'bill' ? 'supplier' : 'customer';
        if ($party === null || ! PartyTax::isUaeRegistered($party)) {
            $warnings[] = 'This '.$who.' is not saved as VAT registered in the UAE with a 15-digit TRN: the reverse charge does not apply to them.';
        } elseif ($kind === 'invoice' && ! PartyTax::hasRcDeclaration($party, substr((string) $document->date, 0, 10))) {
            $warnings[] = 'No reverse-charge declaration of this customer is saved for this date. The law asks the buyer for one before the gold is sold under RCM (Edit customer > reverse-charge declaration).';
        }

        return $warnings;
    }

    /** "UAE DIRHAMS FIVE THOUSAND AND SEVENTY FIVE FILS ONLY"; a currency without its own words: "EUR FIVE THOUSAND AND 75/100 ONLY". */
    public static function moneyWords(float $amount, string $currency): string
    {
        $words = PrintLocale::spellout();
        $hundredths = (int) round(abs($amount) * 100);
        [$major, $minor] = self::CURRENCY_WORDS[strtoupper($currency)] ?? [$currency, null];
        $text = pt($major).' '.self::spell($words, intdiv($hundredths, 100));
        if ($rest = $hundredths % 100) {
            $text .= ' '.pt('and').' '.($minor === null ? $rest.'/100' : self::spell($words, $rest).' '.pt($minor));
        }

        return mb_strtoupper($text.' '.pt('Only'));
    }

    /** "PURE GOLD FOUR HUNDRED NINETY SEVEN GRAMS AND NINE HUNDRED MILLIGRAMS ONLY" */
    public static function gramWords(float $grams, string $metal): string
    {
        $words = PrintLocale::spellout();
        $milligrams = (int) round(abs($grams) * 1000);
        $text = pt('Pure '.$metal).' '.self::spell($words, intdiv($milligrams, 1000)).' '.pt('Grams');
        if ($rest = $milligrams % 1000) {
            $text .= ' '.pt('and').' '.self::spell($words, $rest).' '.pt('Milligrams');
        }

        return mb_strtoupper($text.' '.pt('Only'));
    }

    private static function spell(NumberFormatter $words, int $number): string
    {
        return str_replace('-', ' ', (string) $words->format($number));
    }

    /** A panel record or a query row, as a plain row. */
    private static function row(object $document): object
    {
        return $document instanceof Model ? (object) $document->getAttributes() : $document;
    }

    private static function rounded(mixed $amount): float
    {
        return round((float) $amount, (int) cfg('amount_accuracy'));
    }

    /**
     * The lines split into making and gold value, their totals and the VAT Summary.
     *
     * @param  float  $vat  the VAT of the whole document
     * @return array{lines: list<array<string, mixed>>, hasStones: bool, noGold: bool, making: float, gold: float, stones: float, amount: float,
     *     vat: float, summary: list<array{mark: string, label: string, net: float|null, rate: float|null, vat: float, gross: float|null}>, rates: array<string, float>}
     */
    private static function lines(object $document, iterable $lines, TaxInvoice $tax, float $vat): array
    {
        $noGold = NoGoldValue::of($document);
        // TaxInvoice adds a row of its own for a line's stones
        $taxLines = array_values(array_filter($tax->lines, fn (array $line) => ! ($line['stones'] ?? false)));

        $rows = [];
        $taxed = []; // VAT rate => the making it is charged on
        $free = []; // tax code => net
        $rcm = 0.0;
        foreach ($lines as $i => $line) {
            $making = (float) $line->totalmaking;
            $stones = (float) ($line->stone_value ?? 0);
            $amount = (float) $line->subtotal;
            $gold = $noGold ? 0.0 : $amount - $making - $stones;
            $code = $taxLines[$i]['code'] ?? '';

            if ($code === 'RC') {
                $rcm += $making + $gold;
            } elseif (abs($vat) >= 0.005 && abs((float) $line->vat) >= 0.005) {
                $rate = (string) (float) ($line->vat_rate ?? cfg('vat_rate', 5));
                $taxed[$rate] = ($taxed[$rate] ?? 0.0) + $making;
                $rcm += $gold;
            } elseif (in_array($code, self::NOT_CHARGED, true)) {
                $free[$code] = ($free[$code] ?? 0.0) + $making + $gold;
            } else {
                $free['ZR'] = ($free['ZR'] ?? 0.0) + $making;
                $rcm += $gold;
            }

            $rows[] = [
                'description' => (string) $line->description,
                'pcs' => (float) $line->quantity,
                'gweight' => (float) $line->gweight,
                'stone_weight' => (float) ($line->stone_weight ?? 0),
                'purity' => (float) $line->purity,
                'pweight' => (float) $line->pweight,
                'rate' => (float) $line->unitmaking,
                'making' => $making,
                'gold' => $gold,
                'stones' => $stones,
                'amount' => $amount,
            ];
        }
        $sum = fn (string $field): float => array_sum(array_column($rows, $field));
        ksort($taxed, SORT_NUMERIC);

        // the VAT of each rate; the halfpennies of the rounding stay on the first one
        $rates = array_map(fn (float $net, int|string $rate): float => self::rounded($net * (float) $rate / 100), $taxed, array_keys($taxed));
        $rates = array_combine(array_keys($taxed), $rates);
        if ($rates !== []) {
            $rates[array_key_first($rates)] += $vat - array_sum($rates);
        }

        $summary = [];
        foreach ($taxed as $rate => $net) {
            $summary[] = ['mark' => '*', 'label' => 'VAT '.$rate, 'net' => $net, 'rate' => (float) $rate, 'vat' => $rates[$rate], 'gross' => $net + $rates[$rate]];
        }
        // the metal of an Unfix document without its gold value: no amount to state, the row says it is RCM
        $summary[] = ['mark' => '**', 'label' => 'RCM', 'net' => $noGold && $rcm == 0.0 ? null : $rcm, 'rate' => null, 'vat' => 0.0, 'gross' => $noGold && $rcm == 0.0 ? null : $rcm];
        foreach ($free as $code => $net) {
            if (abs($net) >= 0.005) {
                $summary[] = ['mark' => '', 'label' => $code.' 0%', 'net' => $net, 'rate' => null, 'vat' => 0.0, 'gross' => $net];
            }
        }
        if ($sum('stones') != 0.0) {
            $summary[] = ['mark' => '', 'label' => 'Stones 0%', 'net' => $sum('stones'), 'rate' => null, 'vat' => 0.0, 'gross' => $sum('stones')];
        }

        return [
            'lines' => $rows,
            'hasStones' => $sum('stones') != 0.0 || $sum('stone_weight') != 0.0,
            'noGold' => $noGold,
            'quantity' => $sum('pcs'),
            'gweight' => $sum('gweight'),
            'stoneWeight' => $sum('stone_weight'),
            'pweight' => $sum('pweight'),
            'making' => $sum('making'),
            'gold' => $sum('gold'),
            'stones' => $sum('stones'),
            'amount' => $sum('amount'),
            'vat' => $vat,
            'summary' => $summary,
            'rates' => $rates,
        ];
    }

    /**
     * "We have made the following entries in your account with us": the document's own effect, without its
     * hedging (page 2 states that): money, and the pure grams of an Unfix document.
     *
     * @return list<array{credited: bool, label: string, figure: string, words: string}>
     */
    private static function entries(string $kind, object $document, float $due, string $currency): array
    {
        $entries = [[
            'credited' => $kind === 'bill',
            'label' => $currency,
            'figure' => number_format($due, (int) cfg('amount_accuracy')),
            'words' => self::moneyWords($due, $currency),
        ]];
        foreach (DocumentHedgeVoucher::net($kind, $document, [])['metals'] as $metal) {
            $name = ucfirst(mb_strtolower(str_replace('(g)', '', $metal['label'])));
            $entries[] = self::gramEntry($metal['credited'], $name, $metal['pweight']);
        }

        return $entries;
    }

    /** @return array{credited: bool, label: string, figure: string, words: string} */
    private static function gramEntry(bool $credited, string $metal, float $grams): array
    {
        return [
            'credited' => $credited,
            'label' => mb_strtoupper(pt($metal)),
            'figure' => number_format($grams, (int) cfg('weight_accuracy')),
            'words' => self::gramWords($grams, $metal),
        ];
    }

    /**
     * The hedging pages: one per direction of the fixings the document raised (normally one), with the
     * fixing's own entries, as the trade prints them: a Buy credits the party the money and debits it the
     * grams, a Sell the other way round.
     *
     * @return list<array<string, mixed>>
     */
    private static function hedgings(string $kind, object $document, string $number): array
    {
        $pages = [];
        $weight = (int) cfg('weight_accuracy');
        $accuracy = (int) cfg('amount_accuracy');
        foreach (collect(HedgeFixingVoucher::fixings($kind, (int) $document->id))->groupBy(fn ($f) => (int) $f->type) as $type => $fixings) {
            $sell = (int) $type === HedgeFixing::SELL;
            $first = $fixings->first();
            $currency = (string) fetchcurrencyabb($first->currency ?: 1);
            $amount = (float) $fixings->sum(fn ($f) => (float) $f->amount);
            $deals = [];
            $metals = [];
            foreach ($fixings as $fixing) {
                $metal = DocumentHedgeVoucher::metalName((int) ($fixing->metal_type_id ?? 1));
                $metals[$metal] = ($metals[$metal] ?? 0.0) + (float) $fixing->pweight;
                $deals[] = [
                    'metal' => $metal,
                    'grams' => number_format((float) $fixing->pweight, $weight),
                    'rate' => self::rate($fixing),
                    'value' => $currency.' '.number_format((float) $fixing->amount, $accuracy),
                ];
            }
            $entries = [[
                'credited' => ! $sell,
                'label' => $currency,
                'figure' => number_format($amount, $accuracy),
                'words' => self::moneyWords($amount, $currency),
            ]];
            foreach ($metals as $metal => $grams) {
                $entries[] = self::gramEntry($sell, $metal, $grams);
            }

            $pages[] = [
                'title' => $sell ? 'Sale Hedging' : 'Purchase Hedging',
                'copy' => $sell ? "Customer's Copy" : "Supplier's Copy",
                'signature' => $sell ? "Customer's Signature" : "Supplier's Signature",
                'did' => $sell ? 'Sold' : 'Bought',
                'number' => ($sell ? 'SHV' : 'PHV').'-'.$document->id,
                'date' => (string) $first->date,
                'time' => substr((string) $first->created_at, 11, 8),
                'currency' => $currency,
                'metals' => implode(' / ', array_keys($metals)),
                'deals' => $deals,
                'entries' => $entries,
                'remarks' => pt('Hedging for :number', ['number' => $number]).($deals[0]['rate'] !== '' ? ' @ '.$deals[0]['rate'] : ''),
            ];
        }

        return $pages;
    }

    /** The metal in the heading: the document's own, Gold on one of several metals (it carries the gold rate). */
    private static function metal(object $document): string
    {
        return DocumentHedgeVoucher::metalName((int) ($document->metal_type_id ?? Metal::GOLD) ?: Metal::GOLD);
    }

    /** "GOZ 3,705.00" (US$ per ounce of gold); another metal has no ounce rate: "AED 5.86/g". '' without a rate. */
    private static function rate(object $row): string
    {
        $accuracy = (int) cfg('amount_accuracy');
        $gold = ((int) ($row->metal_type_id ?? Metal::GOLD) ?: Metal::GOLD) === Metal::GOLD;
        $rate = $gold ? (float) ($row->metalozrate ?? 0) : self::metalRate($row);
        if ($rate <= 0) {
            return '';
        }

        return $gold ? 'GOZ '.number_format($rate, $accuracy) : fetchcurrencyabb(1).' '.number_format($rate, $accuracy).'/'.pt('g');
    }

    /** AED per pure gram of a metal other than gold: the document's metal rate, a fixing's gram rate. */
    private static function metalRate(object $row): float
    {
        return property_exists($row, 'metal_rate') ? (float) $row->metal_rate : HedgeFixingVoucher::gramRate($row);
    }

    /** "30 days" to the due date, else how it is paid (Cash, Cheque …) as on the everyday print. */
    private static function creditDays(object $invoice): string
    {
        $due = substr((string) ($invoice->due_date ?? ''), 0, 10);
        $days = $due === '' || str_starts_with($due, '0000') ? 0
            : (int) round((strtotime($due) - strtotime(substr((string) $invoice->date, 0, 10))) / 86400);
        if ($days > 0) {
            return pt(':days days', ['days' => $days]);
        }

        return pt(match ((int) ($invoice->invoiceterm ?? 1)) {
            2 => 'Credit/Debit Card',
            3 => 'Zelle',
            4 => 'Cheque',
            5 => 'Bank Wire',
            default => 'Cash',
        });
    }
}
