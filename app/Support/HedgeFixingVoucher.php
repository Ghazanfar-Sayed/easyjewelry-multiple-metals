<?php

namespace App\Support;

use App\Filament\Support\BillMath;
use App\Services\PartyBalanceService;
use Illuminate\Support\Facades\DB;

/**
 * The "Sales Fixing Hedge Voucher" / "Purchase Fixing Hedge Voucher" of a metal fixing (tbl_fix_metal),
 * built once for both UIs: /admin/print/hedge-voucher/{source}/{id} (Print\FixingHedgeVoucherController)
 * and the Classic /fixinghedgevoucher?source=&id= (Pages\FixinghedgevoucherController) render the same
 * sheet, resources/views/print/fixing-hedge-voucher.blade.php.
 *
 * Sources: fixing (one tbl_fix_metal row, stand-alone or raised by a document), or invoice / bill /
 * opening (every fixing the document raised — one per metal — as the lines of ONE voucher).
 *
 * Direction follows the party ledger of a fixing (PartyBalanceService): a Sell fixing (type 1) adds the
 * amount to the party's money balance and takes the grams off its metal balance, so the voucher reads
 * "Debited <currency> amount" / "Credited <grams> GMS" and is titled Sales Fixing Hedge Voucher (SFS);
 * a Buy fixing (type 0) is the mirror: Purchase Fixing Hedge Voucher (PFS), Credited money / Debited grams.
 *
 * Number: SFS / PFS + the (first) fixing id padded to 10 digits (fixing 52 -> SFS0000000052). The id of a
 * document-raised fixing changes when the document is re-saved (DocumentFixing::raise re-creates it).
 *
 * Net Amount: the total rounded to the nearest whole unit (print only); the Debited / Credited box and
 * the balances keep the exact figures. Balances: "as of" the moment of printing, including this voucher
 * (to the later of today and the fixing date), cash in the party's currency + grams per metal.
 */
final class HedgeFixingVoucher
{
    public const SOURCES = ['fixing', 'invoice', 'bill', 'opening'];

    /** source => [document table, tbl_fix_metal link column, print permission]. */
    private const DOCUMENTS = [
        'fixing' => ['tbl_fix_metal', 'id', 'fix_metal.print'],
        'invoice' => ['tbl_invoice', 'invoice_id', 'invoice.print'],
        'bill' => ['tbl_bill', 'bill_id', 'bill.print'],
        'opening' => ['tbl_opening', 'opening_id', 'opening.print'],
    ];

    public const SELL = 1;

    public static function validSource(?string $source): bool
    {
        return in_array($source, self::SOURCES, true);
    }

    /** The fixing rows the voucher prints, in id order (empty: nothing to print). */
    public static function fixings(string $source, int $id): array
    {
        if (! self::validSource($source) || $id <= 0) {
            return [];
        }

        return DB::table('tbl_fix_metal')->where(self::DOCUMENTS[$source][1], $id)->orderBy('id')->get()->all();
    }

    /** Does the document / fixing have a hedge voucher (the buttons' visibility)? */
    public static function exists(string $source, int|string|null $id): bool
    {
        return self::validSource($source) && (int) $id > 0
            && DB::table('tbl_fix_metal')->where(self::DOCUMENTS[$source][1], (int) $id)->exists();
    }

    public static function permission(string $source): string
    {
        return self::DOCUMENTS[$source][2] ?? 'fix_metal.print';
    }

    /**
     * May the signed-in user print it? Role 1 always; otherwise the print permission of the source and
     * (like every print sheet, Print\PrintController::guard) the document's creator, unless the role sees
     * the documents of all users.
     */
    public static function allowed(string $source, ?object $owner): bool
    {
        if (Legacy::role() === 1) {
            return true;
        }

        if (! LegacyAccess::can(self::permission($source))) {
            return false;
        }

        return $owner === null || Legacy::userId() == ($owner->creator ?? null) || Legacy::seesAllUsers();
    }

    /** Only "may this role print this kind" (the buttons; the sheet checks the creator too). */
    public static function canPrint(string $source): bool
    {
        return Legacy::role() === 1 || LegacyAccess::can(self::permission($source));
    }

    /** Filament print URL. */
    public static function url(string $source, int|string $id): string
    {
        return url('/admin/print/hedge-voucher/'.$source.'/'.(int) $id);
    }

    /** Classic print URL. */
    public static function classicUrl(string $source, int|string $id): string
    {
        return url('/fixinghedgevoucher').'?'.http_build_query(['source' => $source, 'id' => (int) $id]);
    }

    /** The document row that owns the voucher (the fixing itself for source = fixing). */
    public static function owner(string $source, int $id): ?object
    {
        if (! self::validSource($source)) {
            return null;
        }

        return DB::table(self::DOCUMENTS[$source][0])->where('id', $id)->first();
    }

    /** "SFS0000000052" / "PFS0000000052". */
    public static function number(int $type, int|string $fixingId): string
    {
        return ($type === self::SELL ? 'SFS' : 'PFS').str_pad((string) (int) $fixingId, 10, '0', STR_PAD_LEFT);
    }

    public static function title(int $type): string
    {
        return $type === self::SELL ? 'Sales Fixing Hedge Voucher' : 'Purchase Fixing Hedge Voucher';
    }

    /** Net Amount of the print: the total to the nearest whole unit (x.50 and up rounds up). */
    public static function net(float $total): float
    {
        return round($total, 0, PHP_ROUND_HALF_UP);
    }

    /** AED (base currency) per pure gram of a fixing: its stored metalgrate, else from its ounce rate. */
    public static function gramRate(object $fixing): float
    {
        $grate = (float) ($fixing->metalgrate ?? 0);

        return $grate > 0 ? $grate : BillMath::gramRateFromOzRate($fixing->metalozrate ?? 0, $fixing->metalexchangerate ?? 0);
    }

    /**
     * Everything the sheet prints, or null when there is no fixing to print.
     *
     * @return array<string, mixed>|null
     */
    public static function build(string $source, int $id): ?array
    {
        $fixings = self::fixings($source, $id);
        if ($fixings === []) {
            return null;
        }

        $first = $fixings[0];
        $owner = $source === 'fixing' ? $first : self::owner($source, $id);
        $type = (int) $first->type === self::SELL ? self::SELL : 0;
        $currency = (int) ($first->currency ?: 1);
        $currencyabb = (string) fetchcurrencyabb($currency);
        $baseabb = (string) fetchcurrencyabb(1);
        $party = DB::table('tbl_party')->where('id', (int) $first->party)->first();
        $branch = DB::table('tbl_branch')->where('id', (int) $first->branch)->first();

        // ---- lines: one per fixing row (a document hedges each metal with its own fixing) ----
        $lines = [];
        $metals = [];
        foreach ($fixings as $fixing) {
            $metal = Metal::normalise($fixing->metal_type_id ?? null);
            $lines[] = [
                'metal' => $metal,
                'description' => mb_strtoupper(Metal::label($metal)),
                'pweight' => (float) $fixing->pweight,
                'rate' => self::gramRate($fixing),
                'ozrate' => (float) $fixing->metalozrate,
                'amount' => (float) $fixing->amount,
            ];
            $metals[$metal] = ($metals[$metal] ?? 0.0) + (float) $fixing->pweight;
        }
        // ---- stones: a fixing raised by a Fixing & Premium voucher prints that voucher's stones too ----
        $stones = self::stones($fixings);
        $total = array_sum(array_column($lines, 'amount')) + array_sum(array_column($stones, 'amount'));
        $net = self::net($total);

        // ---- the source document: reference date and due date ----
        $document = $source === 'fixing' ? self::linkedDocument($first) : [$source, $owner];
        [$docSource, $docRow] = $document ?? [null, null];
        $referenceDate = $docRow->date ?? $first->date;
        $dueDate = ($docSource === 'invoice' && ! empty($docRow->due_date) && ! str_starts_with((string) $docRow->due_date, '0000'))
            ? $docRow->due_date : null;

        // ---- message: the document owns a document hedge's message, a stand-alone fixing its own ----
        $stored = $docRow !== null && $docSource !== null
            ? ($docRow->print_message ?? null)
            : ($first->print_message ?? null);

        // ---- rates of the header: one line per metal (the sample: "USD 49.60 per OZ / AED 5.86 per GMS") ----
        $rates = [];
        foreach ($lines as $line) {
            $rates[$line['metal']] ??= ['metal' => $line['description'], 'oz' => $line['ozrate'], 'gram' => $line['rate']];
        }

        $words = trim((string) PrintLocale::spellout()->format($net));

        return [
            'source' => $source,
            'id' => $id,
            'fixings' => $fixings,
            'first' => $first,
            'owner' => $owner,
            'type' => $type,
            'title' => self::title($type),
            'number' => self::number($type, $first->id),
            'date' => $first->date,
            'reference' => (string) $first->fixingrefnumber,
            'referenceDate' => $referenceDate,
            'dueDate' => $dueDate,
            'rates' => array_values($rates),
            'lines' => $lines,
            'stones' => $stones,
            'metals' => $metals,
            'total' => $total,
            'net' => $net,
            'words' => $currencyabb.' '.mb_strtoupper(mb_substr($words, 0, 1)).mb_substr($words, 1).' '.pt('Only'),
            'currency' => $currency,
            'currencyabb' => $currencyabb,
            'baseabb' => $baseabb,
            'party' => $party,
            'partyCountry' => Countries::name(Countries::normalize($party->country ?? '')),
            'branch' => $branch,
            'notes' => trim((string) $first->memo),
            'message' => HedgeVoucherMessage::resolve($stored),
            'balances' => self::balances((int) $first->party, $fixings),
            'preparedBy' => (string) (fetchusername(Legacy::userId()) ?? ''),
            'stamppath' => (int) $first->branch === 1 ? 'logo' : (in_array((int) $first->branch, [2, 3, 4], true) ? 'logo1' : 'logo'),
        ];
    }

    /**
     * The party's balance including this voucher: as of the moment of printing, to the later of today
     * and the (latest) fixing date. Money in the party's own currency (fetchpartbal [2] / [4]) and the
     * grams of every metal with a balance (PartyBalanceService::metalBalances); > 0 = the party owes us = Dr.
     *
     * @return array{at: string, todate: string, cash: array{amount: float, currency: string}, metals: list<array{metal: string, grams: float}>}
     */
    public static function balances(int $party, array $fixings): array
    {
        $today = date('Y-m-d');
        $latest = max(array_map(fn (object $f) => (string) $f->date, $fixings));
        $todate = $latest > $today ? $latest : $today;

        $cash = fetchpartbal($party, $todate);
        $weight = (int) cfg('weight_accuracy', 3);
        $metals = [];
        foreach (PartyBalanceService::metalBalances([$party], $todate)[$party] ?? [] as $metal => $grams) {
            if (round((float) $grams, $weight) != 0.0) {
                $metals[] = ['metal' => mb_strtoupper(Metal::label($metal)), 'grams' => (float) $grams];
            }
        }

        return [
            'at' => now()->format('d/m/Y H:i'),
            'todate' => $todate,
            'cash' => ['amount' => (float) ($cash[2] ?? 0), 'currency' => (string) ($cash[4] ?? '')],
            'metals' => $metals,
        ];
    }

    /**
     * The stones of the Fixing & Premium vouchers (tbl_purchase_fixing) the fixings were raised by
     * (App\Support\PurchaseFixingStone): gross, stone and net weight, the stone rate (base currency per
     * gram) and the stone value in the fixing's currency. The fixing's own amount leaves the stones
     * out (their own journal), so the voucher adds them back: the party is credited / debited with both.
     *
     * @param  list<object>  $fixings
     * @return list<array{gross: float, stone: float, net: float, rate: float, value: float, amount: float}>
     */
    public static function stones(array $fixings): array
    {
        $stones = [];
        foreach ($fixings as $fixing) {
            if ((int) ($fixing->purchase_fixing_id ?? 0) <= 0) {
                continue;
            }

            $voucher = DB::table('tbl_purchase_fixing')->where('id', (int) $fixing->purchase_fixing_id)->first();
            if ($voucher === null || ((float) ($voucher->stone_weight ?? 0) <= 0 && abs((float) ($voucher->stone_value ?? 0)) < 0.005)) {
                continue;
            }

            $stones[] = [
                'gross' => (float) $voucher->gross_weight,
                'stone' => (float) $voucher->stone_weight,
                'net' => (float) $voucher->net_weight,
                'rate' => (float) $voucher->stone_rate,
                'value' => (float) $voucher->stone_value,
                'amount' => PurchaseFixingPosting::documentAmount($voucher->stone_value, $voucher->exchangerate),
            ];
        }

        return $stones;
    }

    /** [source, row] of the invoice / bill / opening a fixing was raised by, or null (stand-alone). */
    public static function linkedDocument(object $fixing): ?array
    {
        foreach (['invoice' => 'invoice_id', 'bill' => 'bill_id', 'opening' => 'opening_id'] as $source => $column) {
            if ((int) ($fixing->{$column} ?? 0) > 0) {
                return [$source, DB::table(self::DOCUMENTS[$source][0])->where('id', (int) $fixing->{$column})->first()];
            }
        }

        return null;
    }
}
