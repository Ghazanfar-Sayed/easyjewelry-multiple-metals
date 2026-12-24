<?php

namespace App\Services\EInvoice\Provider;

use App\Support\DebitNote;
use App\Support\EInvoiceCodes;
use App\Support\EInvoiceSettings;
use App\Support\HedgeFixing;
use App\Support\PostedDocument;
use App\Support\ReturnNote;
use Illuminate\Support\Facades\DB;

/**
 * A posted document (tbl_einvoice.snapshot, as it was posted) as a transaction of VyaparProvider's API.
 *
 * All amounts are in the base currency (AED), which is what the API takes. Each of our lines becomes up to three
 * lines, because its VAT is seldom on all of it (App\Support\HedgeFixing, Stones):
 *   Fix W/O Hedge    metal + making, taxed;  stones, no VAT
 *   Fix, hedged      making, taxed;  metal value, no VAT;  stones, no VAT
 *   Unfix            making, taxed;  stones, no VAT  (the metal is owed in grams: it is not in the document's money)
 * The API has no field for grams next to an amount, so the quantity is 1 and the weight and purity are in the
 * line's description. The document is refused when its lines do not add up to the VAT and total it was posted with.
 */
final class VyaparDocument
{
    private const SALE = 1;

    private const CREDIT_NOTE = 21;

    /** Sale sub type "tax invoice" */
    private const TAX_INVOICE = 2;

    /** Tax rate type "Other": a rate that is not Indian GST. */
    private const VAT = 4;

    /** Tax rate type "Exempted" (its rate is 0). */
    private const EXEMPT = 6;

    /** Our currency abbreviation => the API's currency id (its Appendix A). */
    private const CURRENCIES = ['USD' => 1, 'EUR' => 2, 'GBP' => 3, 'INR' => 4, 'CNY' => 6, 'CHF' => 9, 'HKD' => 10, 'SGD' => 11, 'TRY' => 20,
        'PKR' => 35, 'AED' => 41, 'SAR' => 42, 'KWD' => 43, 'QAR' => 44, 'OMR' => 45, 'BHD' => 46];

    /**
     * The entry of `transactions`.
     *
     * @return array<string, mixed>
     *
     * @throws ProviderError when the document cannot be sent as it is
     */
    public static function transaction(object $einvoice, int $partyId): array
    {
        $snapshot = json_decode((string) $einvoice->snapshot, true);
        $type = (string) $einvoice->doc_type;
        $header = (array) ($snapshot['header'] ?? []);
        $sale = $type !== PostedDocument::SALES_RETURN;
        $date = substr((string) $einvoice->issue_date, 0, 10);

        $entry = [
            'txn_type' => $sale ? self::SALE : self::CREDIT_NOTE,
            'txn_sub_type' => $sale ? self::TAX_INVOICE : 0,
            'txn_date' => $date,
            'txn_time' => '12:00:00',
            'party' => ['id' => $partyId],
            'ref_number' => (string) $einvoice->doc_number,
        ];
        if ($sale) {
            $due = EInvoiceSettings::parseDate($header['due_date'] ?? null) ?? EInvoiceSettings::defaultDueDate($date);
            $entry['due_date'] = max($date, (string) $due);
        }
        if (($currency = self::currency($header)) !== null) {
            $entry['currency'] = $currency;
        }

        $entry += self::reference($type, $header);
        $lines = self::lines($type, $header, (array) ($snapshot['lines'] ?? []));
        if ($lines === []) {
            throw new ProviderError($einvoice->doc_number.' has no line with an amount to send.');
        }

        $net = $vat = 0.0;
        foreach ($lines as $line) {
            $net += $line['price_per_unit'];
            $vat += $line['item_tax']['amount'] ?? 0;
        }
        $total = round((float) $einvoice->total, 2);
        $roundOff = round($total - round($net + $vat, 2), 2);
        // a cent of rounding per line, and the rounding the document itself carries
        $cents = 0.01 * (count($lines) + 1);
        $rounding = abs((float) ($header['roundoff'] ?? 0) * (float) ($header['exchangerate'] ?? 1));
        if (abs($vat - (float) $einvoice->vat) > $cents + $rounding + 0.00001 || abs($roundOff) > $cents + $rounding + 0.00001) {
            throw new ProviderError(sprintf(
                '%s is not sent: its lines add up to %s with VAT %s, but it was posted with a total of %s and VAT %s.',
                $einvoice->doc_number, number_format($net + $vat, 2), number_format($vat, 2), number_format($total, 2), number_format((float) $einvoice->vat, 2),
            ));
        }

        return $entry + ['lineitems' => $lines, 'round_off_amount' => $roundOff, 'total_amount' => $total];
    }

    /** @return list<array<string, mixed>> */
    private static function lines(string $type, array $header, array $rows): array
    {
        [$table, , , , , , $fixColumn] = PostedDocument::TYPES[$type];
        $fix = (int) ($header[$fixColumn] ?? 0) === HedgeFixing::FIX;
        $hedge = $header[HedgeFixing::COLUMNS[$table] ?? ''] ?? HedgeFixing::WITHOUT;
        $wholeTaxed = HedgeFixing::taxedOnSubtotal($header[$fixColumn] ?? 0, $hedge);
        $rate = (float) ($header['exchangerate'] ?? 1) ?: 1.0;
        $items = DB::table('tbl_item')->whereIn('id', array_column($rows, 'item_id'))->get(['id', 'item_code', 'description'])->keyBy('id');

        $out = [];
        foreach ($rows as $row) {
            $item = $items[$row['item_id']] ?? null;
            $name = trim((string) ($item->description ?? '')) ?: (trim((string) ($item->item_code ?? '')) ?: 'Item '.(int) $row['item_id']);
            $code = strtoupper(trim((string) ($row['vat_code'] ?? '')));
            $vatRate = match ($code) {
                'SR' => (float) $row['vat_rate'],
                'ZR', 'EX' => 0.0,
                default => null,
            };
            $stones = (float) ($row['stone_value'] ?? 0);
            $subtotal = (float) $row['subtotal'];
            $making = (float) $row['totalmaking'];

            $parts = $wholeTaxed
                ? [['', $subtotal - $stones, $vatRate]]
                : [[' - making charges', $making, $vatRate], [' - metal value', $fix ? $subtotal - $making - $stones : 0.0, null]];
            $parts[] = [' - stones', $stones, null];

            foreach ($parts as [$suffix, $amount, $partRate]) {
                $amount = round($amount * $rate, 2);
                if ($amount == 0) {
                    continue;
                }
                $line = [
                    'item' => ['name' => mb_substr($name, 0, 230).$suffix],
                    'quantity' => 1,
                    'price_per_unit' => $amount,
                    'description' => self::lineText($row),
                ];
                if ($partRate !== null) {
                    $line['item_tax'] = ['rate' => $partRate, 'rate_type' => $code === 'EX' ? self::EXEMPT : self::VAT, 'amount' => round($amount * $partRate / 100, 2)];
                }
                $out[] = $line;
            }
        }

        return $out;
    }

    /** "Bangle set, 3 pcs, gross weight 25.500 g, purity 0.875" */
    private static function lineText(array $row): string
    {
        $weights = (int) cfg('weight_accuracy');

        return implode(', ', array_filter([
            trim((string) preg_replace('/\s+/u', ' ', (string) ($row['description'] ?? ''))),
            (float) ($row['quantity'] ?? 0) > 0 ? rtrim(rtrim(number_format((float) $row['quantity'], 3, '.', ''), '0'), '.').' pcs' : '',
            (float) ($row['gweight'] ?? 0) > 0 ? 'gross weight '.number_format((float) $row['gweight'], $weights, '.', '').' g' : '',
            (float) ($row['purity'] ?? 0) > 0 ? 'purity '.(float) $row['purity'] : '',
        ], 'strlen'));
    }

    /** The invoice a credit note / debit note corrects, and why. @return array<string, string> */
    private static function reference(string $type, array $header): array
    {
        if ($type === PostedDocument::SALES_RETURN) {
            $original = DB::table('tbl_invoice')->where('id', (int) ($header['original_invoice_id'] ?? 0))->first();
            $reason = (string) ($header['credit_note_reason_code'] ?? '');
            $out = $original === null ? [] : [
                'originating_ref_number' => ReturnNote::invoiceNumber($original),
                'originating_date' => substr((string) $original->date, 0, 10),
            ];

            return $out + ($reason === '' ? [] : ['description' => 'Credit note reason: '.(EInvoiceCodes::CREDIT_NOTE_REASONS[$reason] ?? $reason)]);
        }
        if ($type === PostedDocument::DEBIT_NOTE) {
            // the API has no sales debit note (its type 23 is a purchase return): a tax invoice that names the original
            $original = DB::table('tbl_invoice')->where('id', (int) ($header['debit_note_of'] ?? 0))->first();
            $reason = trim((string) ($header['debit_note_reason'] ?? ''));

            return ['description' => 'Tax debit note '.DebitNote::PREFIX.'-'.(int) $header['id']
                .($original !== null ? ' to invoice '.ReturnNote::invoiceNumber($original) : '').($reason !== '' ? ': '.$reason : '')];
        }

        return [];
    }

    /** @return array{uid: int, exchange_rate: float}|null null for a document in the base currency */
    private static function currency(array $header): ?array
    {
        $row = DB::table('tbl_currency')->where('id', (int) ($header['currency'] ?? 0))->first();
        if ($row === null || (int) $row->primary_currency === 1) {
            return null;
        }
        $code = strtoupper(trim((string) $row->currency_abbreviation));
        if (! isset(self::CURRENCIES[$code])) {
            throw new ProviderError('The currency '.$code.' is not one the ASP connection knows.');
        }

        return ['uid' => self::CURRENCIES[$code], 'exchange_rate' => (float) $header['exchangerate']];
    }
}
