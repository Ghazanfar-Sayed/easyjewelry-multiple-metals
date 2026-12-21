<?php

namespace App\Services\EInvoice\Provider;

use App\Services\EInvoice\Inbound\InboundDocument;
use App\Services\EInvoice\Inbound\UblParser;
use App\Services\EInvoice\Inbound\UblWriter;
use App\Support\Stones;
use Illuminate\Support\Facades\DB;

/**
 * Made-up received supplier documents (EINVOICE_PROVIDER=sample) so the "Received e-invoices" screens can be tried
 * on a dev / testing site without a provider key. Never calls anything outside the database.
 *
 * Five documents a day, ids "sample-{Ymd}-{n}" (the same all day, so repeated syncs add nothing), built from the
 * data that is there:
 *   1. an invoice matching an existing VAT bill (same supplier, its ref number, its total, its date);
 *   2. an invoice 0.50 off another VAT bill's total (a difference to confirm);
 *   3. a credit note against document 1;
 *   4. an invoice from a TRN no party has (a new supplier);
 *   5. an ordinary invoice with two lines.
 * Suppliers are the parties with a 15-digit TRN; with none, the fixed "Sample Gold Trading LLC" (TRN
 * 100000000000003). The buyer is the shop (Settings › General TRN). Each has a PINT-AE XML (UblWriter).
 */
class SampleProvider implements EInvoiceProvider
{
    public const NAME = 'sample';

    public const LABEL = 'Sample data';

    public const FAKE_SUPPLIER = [
        'trn' => '100000000000003', 'name' => 'Sample Gold Trading LLC', 'address' => 'Shop 12, Gold Souk, Deira',
        'city' => 'Dubai', 'emirate' => 'DXB', 'country' => 'AE',
    ];

    public const NEW_SUPPLIER = [
        'name' => 'Sample Diamond House FZE', 'address' => 'Unit 4, Almas Tower, JLT', 'city' => 'Dubai', 'emirate' => 'DXB', 'country' => 'AE',
    ];

    /** Day (Ymd) => documents, per request. @var array<string, list<InboundDocument>> */
    private array $memo = [];

    public function name(): string
    {
        return self::NAME;
    }

    public function label(): string
    {
        return self::LABEL;
    }

    public function mode(): string
    {
        return 'sample';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function testConnection(): array
    {
        $trn = UblParser::shopTrn();

        return [
            'ok' => true,
            'mode' => 'sample',
            'name' => (string) cfg('company_name'),
            'trn' => $trn,
            'peppol_id' => $trn !== null && strlen($trn) === 15 ? '0235:'.substr($trn, 0, 10) : null,
        ];
    }

    public function listInbound(?string $cursor): InboundPage
    {
        $documents = array_map(function (InboundDocument $doc) {
            $summary = clone $doc;
            $summary->lines = [];

            return $summary;
        }, $this->documents(date('Ymd')));

        return new InboundPage($documents, date('Y-m-d'), false);
    }

    public function getInbound(string $id, string $kind): InboundDocument
    {
        $day = preg_match('/^sample-(\d{8})-\d+$/', $id, $m) ? $m[1] : null;
        foreach ($day !== null ? $this->documents($day) : [] as $doc) {
            if ($doc->providerDocumentId === $id) {
                return clone $doc;
            }
        }

        throw new ProviderError('Sample document '.$id.' does not exist.', 'not_found', 404);
    }

    public function fetchXml(string $id, string $kind): ?string
    {
        return UblWriter::write($this->getInbound($id, $kind));
    }

    // ---- the documents --------------------------------------------------------------------------

    /** @return list<InboundDocument> */
    private function documents(string $day): array
    {
        if (isset($this->memo[$day])) {
            return $this->memo[$day];
        }
        $date = substr($day, 0, 4).'-'.substr($day, 4, 2).'-'.substr($day, 6, 2);
        $shopTrn = UblParser::shopTrn() ?? '100000000000003';
        $shopName = (string) cfg('company_name') ?: 'Our shop';
        $suppliers = $this->suppliers();
        [$first, $second] = [$suppliers[0], $suppliers[1] ?? $suppliers[0]];
        $bills = $this->vatBills();
        $docs = [];

        // 1. matches a bill exactly
        $bill = $bills[0] ?? null;
        $docs[] = $bill !== null
            ? $this->fromBill($day, 1, $bill, 0.0, 'Matches bill #'.$bill->id)
            : $this->invoice($day, 1, $first, 'SINV-'.$day.'-1', $date, [['Gold bar 999.9 making charges', 100, 'GRM', 95.0]], 'No VAT bill to match: an ordinary invoice');
        // 2. a bill with a small difference
        $bill2 = $bills[1] ?? null;
        $docs[] = $bill2 !== null
            ? $this->fromBill($day, 2, $bill2, 0.50, 'Bill #'.$bill2->id.' + 0.50')
            : $this->invoice($day, 2, $second, 'SINV-'.$day.'-2', $date, [['Gold chain 22K making charges', 48.250, 'GRM', 12.0]], 'Second ordinary invoice');
        // 3. a credit note against document 1
        $credit = $this->invoice($day, 3, $docs[0]->seller, 'SCN-'.$day.'-3', $date, [['Returned: Gold bar making charges', 10, 'GRM', 50.0]], 'Credit note against '.$docs[0]->number, InboundDocument::CREDIT_NOTE);
        $credit->previousNumber = $docs[0]->number;
        $credit->dueDate = null;
        $docs[] = $credit;
        // 4. an unknown supplier
        $docs[] = $this->invoice($day, 4, self::NEW_SUPPLIER + ['trn' => $this->unknownTrn()], 'DH-'.$day.'-4', $date, [['Loose diamond 0.50 ct VS1 G', 1, 'CTM', 4200.0]], 'Supplier not in the parties');
        // 5. an ordinary invoice with two lines
        $docs[] = $this->invoice($day, 5, $second, 'SINV-'.$day.'-5', $date, [
            ['Gold ring 18K making charges', 12.5, 'GRM', 30.0],
            ['Hallmarking and certification', 2, 'H87', 75.0],
        ], 'Ordinary invoice, two lines');

        foreach ($docs as $doc) {
            $doc->buyerTrn = $shopTrn;
            $doc->buyerName = $shopName;
            $doc->buyerPeppolId = '0235:'.substr($shopTrn, 0, 10);
        }

        return $this->memo[$day] = $docs;
    }

    /** @return list<array<string, ?string>> suppliers (parties with a 15-digit TRN, else the fake one) */
    private function suppliers(): array
    {
        $parties = DB::table('tbl_party')->whereRaw("trn REGEXP '^[0-9]{15}$'")->orderBy('id')->limit(3)->get();
        $out = [];
        foreach ($parties as $p) {
            $out[] = [
                'trn' => $p->trn, 'name' => trim((string) $p->party_name), 'address' => trim((string) $p->address) ?: null,
                'city' => trim((string) ($p->city ?? '')) ?: null, 'emirate' => trim((string) ($p->emirate ?? '')) ?: null, 'country' => trim((string) ($p->country ?? '')) ?: 'AE',
            ];
        }

        return $out !== [] ? $out : [self::FAKE_SUPPLIER];
    }

    /** The two newest VAT bills of parties with a TRN that are not matched to a received document. */
    private function vatBills(): array
    {
        return DB::table('tbl_bill as b')
            ->join('tbl_party as p', 'p.id', '=', 'b.party')
            ->leftJoin('tbl_currency as c', 'c.id', '=', 'b.currency')
            ->where('b.billtax', 1)->whereNull('b.voided_at')->where('b.total', '>', 0)
            ->whereRaw("p.trn REGEXP '^[0-9]{15}$'")
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('tbl_einvoice_inbound as i')
                ->where('i.match_type', 'bill')->whereColumn('i.match_id', 'b.id'))
            ->orderByDesc('b.date')->orderByDesc('b.id')->limit(2)
            ->get(['b.*', 'p.trn', 'p.party_name', 'p.address', 'p.city', 'p.emirate', 'p.country', 'c.currency_abbreviation'])
            ->all();
    }

    private function fromBill(string $day, int $n, object $bill, float $extra, string $scenario): InboundDocument
    {
        $vat = (int) $bill->billtype === 2
            ? (float) $bill->total - (float) $bill->subtotal + (float) $bill->roundoff
            : Stones::makingVat($bill);
        $vat = round($vat, 2);
        $total = round((float) $bill->total + $extra, 2);
        $net = round($total - $vat, 2);
        $currency = strtoupper((string) ($bill->currency_abbreviation ?: 'AED'));
        $seller = [
            'trn' => $bill->trn, 'name' => trim((string) $bill->party_name), 'address' => trim((string) $bill->address) ?: null,
            'city' => trim((string) ($bill->city ?? '')) ?: null, 'emirate' => trim((string) ($bill->emirate ?? '')) ?: null, 'country' => trim((string) ($bill->country ?? '')) ?: 'AE',
        ];
        $doc = $this->base($day, $n, $seller, trim((string) $bill->billrefnumber) ?: 'SINV-'.$bill->id, (string) $bill->date, $scenario);
        $doc->currency = $currency;
        $doc->fxRate = $currency === 'AED' ? 1.0 : max(0.000001, (float) $bill->exchangerate);
        $doc->net = $net;
        $doc->vat = $vat;
        $doc->total = $total;
        $doc->lines = [[
            'description' => 'Purchase as per bill ref '.$doc->number, 'quantity' => 1.0, 'unit_code' => 'H87', 'unit_price' => $net,
            'net' => $net, 'vat_category' => $vat != 0 ? 'S' : 'Z', 'vat_rate' => $vat != 0 ? 5.0 : 0.0, 'vat' => $vat,
        ]];

        return $doc;
    }

    /** @param  list<array{0: string, 1: float, 2: string, 3: float}>  $lines  [description, quantity, unit, price] */
    private function invoice(string $day, int $n, array $seller, string $number, string $date, array $lines, string $scenario, string $kind = InboundDocument::INVOICE): InboundDocument
    {
        $doc = $this->base($day, $n, $seller, $number, $date, $scenario, $kind);
        foreach ($lines as [$description, $qty, $unit, $price]) {
            $net = round($qty * $price, 2);
            $doc->lines[] = ['description' => $description, 'quantity' => (float) $qty, 'unit_code' => $unit, 'unit_price' => (float) $price,
                'net' => $net, 'vat_category' => 'S', 'vat_rate' => 5.0, 'vat' => round($net * 0.05, 2)];
        }
        $doc->net = round(array_sum(array_column($doc->lines, 'net')), 2);
        $doc->vat = round(array_sum(array_column($doc->lines, 'vat')), 2);
        $doc->total = round($doc->net + $doc->vat, 2);

        return $doc;
    }

    private function base(string $day, int $n, array $seller, string $number, string $date, string $scenario, string $kind = InboundDocument::INVOICE): InboundDocument
    {
        $trn = InboundDocument::digits($seller['trn'] ?? null);
        $seller['peppol_id'] = $trn !== null && strlen($trn) >= 10 ? '0235:'.substr($trn, 0, 10) : null;

        return new InboundDocument(
            kind: $kind,
            number: $number,
            issueDate: $date,
            dueDate: $kind === InboundDocument::INVOICE ? date('Y-m-d', strtotime($date.' +30 days')) : null,
            seller: $seller,
            typeCode: $kind === InboundDocument::CREDIT_NOTE ? '381' : '380',
            provider: self::NAME,
            providerDocumentId: 'sample-'.$day.'-'.$n,
            providerStatus: 'received',
            raw: ['sample' => true, 'scenario' => $scenario],
            note: 'Sample document — '.$scenario,
        );
    }

    /** A valid-looking TRN (15 digits, ends in 03) that no party has. */
    private function unknownTrn(): string
    {
        for ($i = 9; $i < 1000; $i++) {
            $trn = sprintf('1%012d03', 987654000 + $i);
            if (! DB::table('tbl_party')->where('trn', $trn)->exists()) {
                return $trn;
            }
        }

        return '100999999999903';
    }
}
