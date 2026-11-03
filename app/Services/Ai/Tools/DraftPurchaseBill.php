<?php

namespace App\Services\Ai\Tools;

use App\Filament\Support\BillMath;
use App\Services\Ai\AiDrafts;
use App\Services\Ai\AiFiles;
use App\Support\LegacyAccess;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Prepares a purchase bill from a supplier's invoice the user attached (a PDF or a photo), for the
 * user to check and save in Enter Bill Wholesale / Enter Bill. The model only copies what is
 * printed; Laravel finds the supplier and the items, works out every derived figure (pure weight,
 * making from a rate per gram) and checks them against the printed ones, so a misread digit shows
 * as a mismatch instead of reaching the books. Nothing is saved: the form computes the amounts,
 * and on save the supplier's original file is attached to the bill.
 */
class DraftPurchaseBill extends Tool
{
    /** Words of a printed line that do not tell items apart. */
    private const NOISE = ['gold', 'karat', 'carat', 'kt', 'pcs', 'pc', 'piece', 'pieces', 'nos', 'new', 'with', 'and', 'the', 'for', 'item', 'items', 'jewellery', 'jewelry', 'plain', 'yellow', 'gms', 'gram', 'grams', 'weight'];

    public function name(): string
    {
        return 'draft_purchase_bill';
    }

    public function description(): string
    {
        return 'Prepare a purchase bill from a supplier\'s invoice (an attached PDF / photo, or lines the user typed) for the user to review and save themselves. '
            .'Copy every value exactly as printed — never work out, round or fill in a value that is not printed (use 0 / ""); the system computes pure weights and making, checks them against the printed ones and reports any mismatch. '
            .'form: "wholesale" when the invoice charges making (per gram or per line), "retail" when it only prices each line. '
            .'The system matches the supplier to a party and each line to an item; if it answers that a name is ambiguous or not found, ask the user.';
    }

    protected function properties(): array
    {
        return [
            'supplier' => ['type' => 'string', 'description' => 'supplier name as printed / said'],
            'supplier_id' => ['type' => 'integer', 'description' => 'tbl_party.id of the supplier when known (the user gave it, or list_records parties showed it — needed when names repeat); 0 = find by name'],
            'branch' => ['type' => 'integer', 'description' => 'tbl_branch.id; 0 = the supplier\'s branch / the user\'s branch'],
            'date' => ['type' => 'string', 'description' => 'invoice date YYYY-MM-DD; "" = today'],
            'supplier_invoice_number' => ['type' => 'string', 'description' => 'the supplier\'s invoice number, or ""'],
            'form' => ['type' => 'string', 'enum' => ['wholesale', 'retail']],
            'bill_type' => ['type' => 'string', 'description' => 'unfix (gold owed as metal) | fix (gold priced) | "" = wholesale unfix, retail fix'],
            'vat' => ['type' => 'boolean', 'description' => 'true when the invoice charges VAT'],
            'gold_rate_g' => ['type' => 'number', 'description' => 'pure (24K) gold rate per gram printed on a fix invoice, in the base currency; else 0'],
            'source_file' => ['type' => 'string', 'description' => 'id of the attached file the invoice was read from, or ""'],
            'lines' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'description' => ['type' => 'string', 'description' => 'the line as printed'],
                        'item_code' => ['type' => 'string', 'description' => 'our item code when the user said it, else ""'],
                        'karat' => ['type' => 'string', 'description' => 'karat as printed (22K, 21, 18) or ""'],
                        'quantity' => ['type' => 'number', 'description' => 'pieces; 0 when not printed'],
                        'gross_g' => ['type' => 'number'],
                        'purity' => ['type' => 'number', 'description' => 'purity as printed (916, 0.916, 875) or 0'],
                        'pure_g' => ['type' => 'number', 'description' => 'printed pure / fine weight, or 0'],
                        'piece_weights' => ['type' => 'array', 'items' => ['type' => 'number'], 'description' => 'gross weight of each piece when listed, else []'],
                        'making_per_g' => ['type' => 'number', 'description' => 'printed making rate per gram, or 0'],
                        'making_total' => ['type' => 'number', 'description' => 'printed making amount of the line, or 0'],
                        'price' => ['type' => 'number', 'description' => 'retail: printed line amount before VAT, else 0'],
                    ],
                    'required' => ['description', 'item_code', 'karat', 'quantity', 'gross_g', 'purity', 'pure_g', 'piece_weights', 'making_per_g', 'making_total', 'price'],
                    'additionalProperties' => false,
                ],
            ],
            'printed_totals' => [
                'type' => 'object',
                'description' => 'totals printed on the invoice; 0 where none',
                'properties' => [
                    'gross_g' => ['type' => 'number'],
                    'pure_g' => ['type' => 'number'],
                    'making' => ['type' => 'number'],
                    'vat' => ['type' => 'number'],
                    'total' => ['type' => 'number'],
                ],
                'required' => ['gross_g', 'pure_g', 'making', 'vat', 'total'],
                'additionalProperties' => false,
            ],
            'unreadable' => ['type' => 'string', 'description' => 'what could not be read with certainty, or ""'],
        ];
    }

    /** It writes its own tbl_ai_draft row only — never company data. */
    public function readOnly(): bool
    {
        return false;
    }

    /**
     * Its nested lines / totals would push the strict schemas past the API's grammar limit; every
     * value is read defensively below (missing = 0 / "", numbers cast, lists capped) instead.
     */
    public function strict(): bool
    {
        return false;
    }

    public function status(array $input): string
    {
        return 'Preparing the purchase bill for you to review…';
    }

    public function run(array $input, ToolContext $context): string
    {
        $wholesale = ($input['form'] ?? 'wholesale') !== 'retail';
        $page = $wholesale ? 'enterbillwholesale' : 'enterbill';
        if (! AiDrafts::mayCreate('purchase_bill') || ! LegacyAccess::allows($page)) {
            throw new RuntimeException('This user\'s role may not enter purchase bills (permission bill.create, page '.$page.'). Tell the user to ask an admin.');
        }

        [$party, $branch] = AiDrafts::party((string) ($input['supplier'] ?? ''), $context->branch(((int) ($input['branch'] ?? 0)) ?: null), (int) ($input['supplier_id'] ?? 0));
        $date = filled($input['date'] ?? '') ? $context->period($input['date'], $input['date'])[0] : date('Y-m-d');
        $notes = [];
        $checks = [];

        $source = AiFiles::row((string) ($input['source_file'] ?? ''));
        if ($source !== null && (int) $source->conversation_id !== $context->conversationId) {
            $source = null;
        }

        $lines = [];
        foreach (array_slice((array) ($input['lines'] ?? []), 0, 60) as $i => $printed) {
            $lines[] = $this->line((array) $printed, $i + 1, $wholesale, $notes, $checks);
        }
        if ($lines === []) {
            throw new RuntimeException('No lines: give the invoice lines (description, gross weight, purity, making / price as printed).');
        }

        $this->checkTotals($lines, (array) ($input['printed_totals'] ?? []), $wholesale, $checks);

        $type = mb_strtolower(trim((string) ($input['bill_type'] ?? '')));
        $billtype = $type === 'fix' ? 2 : ($type === 'unfix' ? 1 : ($wholesale ? 1 : 2));
        $rate = max(0, (float) ($input['gold_rate_g'] ?? 0));
        $unreadable = trim((string) ($input['unreadable'] ?? ''));
        if ($unreadable !== '') {
            $notes[] = 'not read with certainty: '.mb_substr($unreadable, 0, 300);
        }

        $payload = [
            'form' => $wholesale ? 'wholesale' : 'retail',
            'branch' => $branch,
            'party' => (int) $party->id,
            'date' => $date,
            'billtype' => $billtype,
            'billtax' => ! empty($input['vat']) ? 1 : 2,
            'billrefnumber' => mb_substr(trim((string) ($input['supplier_invoice_number'] ?? '')), 0, 200),
            'metalgrate' => $rate > 0 ? $rate : null,
            'lines' => array_map(fn ($l) => $l['fill'], $lines),
            'printed_total' => max(0, (float) data_get($input, 'printed_totals.total', 0)),
            'checks' => $checks,
            'notes' => $notes,
            'source_file' => $source?->uuid,
            'source_name' => $source?->name,
        ];

        $gross = BillMath::w(array_sum(array_map(fn ($l) => $l['gross'], $lines)));
        $summary = 'Purchase bill ('.($wholesale ? 'Wholesale' : 'Retail').', '.($billtype === 1 ? 'Unfix' : 'Fix').') from '.$party->party_name
            .($payload['billrefnumber'] !== '' ? ', invoice '.$payload['billrefnumber'] : '').', '.date('d/m/Y', strtotime($date))
            .': '.count($lines).' line'.(count($lines) === 1 ? '' : 's').', '.BillMath::fmt($gross, BillMath::weightAccuracy()).' g gross'
            .($checks !== [] ? ' — '.count($checks).' figure'.(count($checks) === 1 ? '' : 's').' to check' : '');

        $card = AiDrafts::create('purchase_bill', $branch, $summary, $payload, $context->conversationId);
        $context->drafts[] = $card;

        $matched = array_map(fn ($l) => '- line '.$l['no'].': '.$l['label'], $lines);

        return 'Draft prepared (nothing saved): '.$summary.".\nLines:\n".implode("\n", $matched)
            .($checks !== [] ? "\nThe printed figures do not agree (the user must check these against the invoice):\n- ".implode("\n- ", $checks) : "\nEvery printed weight and making figure agrees with the system's own calculation.")
            .($notes !== [] ? "\nLeft for the user to complete in the form: ".implode('; ', $notes).'.' : '')
            .($source !== null ? "\nThe supplier's file is attached to the bill when the user saves it." : '')
            ."\nThe user now sees a \"Review & save\" card: the bill form opens filled in, computes the amounts, and they save it themselves. Tell them that, list the mismatches and what is left to complete; do not repeat the lines.";
    }

    /**
     * One printed line: its item, purity and the form's inputs, plus the checks of the printed
     * pure weight, making and piece weights against Laravel's own calculation.
     *
     * @return array{no: int, label: string, gross: float, pure: float, making: float, fill: array<string, mixed>}
     */
    private function line(array $p, int $no, bool $wholesale, array &$notes, array &$checks): array
    {
        $description = trim((string) ($p['description'] ?? ''));
        $gross = BillMath::w(max(0, (float) ($p['gross_g'] ?? 0)));
        $pieces = array_values(array_filter(array_map('floatval', (array) ($p['piece_weights'] ?? [])), fn ($w) => $w > 0));
        $quantity = (int) round(max(0, (float) ($p['quantity'] ?? 0)));

        $printedPurity = (float) ($p['purity'] ?? 0);
        $purity = $printedPurity > 1 ? $printedPurity / 1000 : $printedPurity; // 916 → 0.916
        $karat = $this->karat((string) ($p['karat'] ?? ''), $purity);

        [$item, $why] = $this->item(trim((string) ($p['item_code'] ?? '')), $karat, $description);
        if ($item === null) {
            $notes[] = 'the item of line '.$no.' ("'.mb_substr($description, 0, 60).'"): '.$why;
        }
        if ($purity <= 0) {
            $purity = $item !== null ? (float) $item->actual_purity : 0;
            if ($purity <= 0) {
                $notes[] = 'the purity of line '.$no;
            }
        }
        if ($gross <= 0) {
            $notes[] = 'the gross weight of line '.$no;
        }

        $barcoded = $item !== null && (int) $item->barcodeable === 1;
        if ($pieces !== []) {
            $sum = BillMath::w(array_sum($pieces));
            if (abs($sum - $gross) > $this->weightTolerance($gross)) {
                $checks[] = 'line '.$no.': the pieces add up to '.$this->g($sum).' but the line says '.$this->g($gross);
            }
            if ($quantity > 0 && $quantity !== count($pieces)) {
                $checks[] = 'line '.$no.': '.count($pieces).' piece weights listed for a quantity of '.$quantity;
            }
            $quantity = count($pieces);
        }
        if ($barcoded && $quantity === 0) {
            $quantity = 1;
            $notes[] = 'the number of pieces of line '.$no;
        }
        if ($barcoded && $pieces === [] && $quantity > 1) {
            // each piece gets its own barcode and tag weight; one piece takes the line's weight
            $notes[] = 'the weight of each of the '.$quantity.' pieces of line '.$no;
        }

        $pure = BillMath::pureWeight($gross, $purity);
        $printedPure = (float) ($p['pure_g'] ?? 0);
        if ($printedPure > 0 && $purity > 0 && abs($printedPure - $pure) > $this->weightTolerance($pure)) {
            $checks[] = 'line '.$no.': pure weight printed '.$this->g($printedPure).', but '.$this->g($gross).' × '.rtrim(rtrim(number_format($purity, 4), '0'), '.').' = '.$this->g($pure);
        }

        $making = 0.0;
        $fill = [
            'item_id' => $item?->id,
            'description' => mb_substr($description !== '' ? $description : (string) ($item->description ?? ''), 0, 1000),
            'purity' => $purity > 0 ? $purity : null,
            'quantity' => $quantity,
            'gweight' => $gross > 0 ? $gross : null,
            'pieces' => $barcoded ? $pieces : [],
        ];
        if ($wholesale) {
            $perGram = max(0, (float) ($p['making_per_g'] ?? 0));
            $printedMaking = max(0, (float) ($p['making_total'] ?? 0));
            $computed = $perGram > 0 ? BillMath::wholesaleTotalMaking($perGram, $gross) : 0.0;
            if ($printedMaking > 0 && $perGram > 0 && abs($printedMaking - $computed) > $this->amountTolerance($computed)) {
                $checks[] = 'line '.$no.': making printed '.$this->money($printedMaking).', but '.$this->g($gross).' × '.$this->money($perGram).' = '.$this->money($computed);
            }
            $making = $printedMaking > 0 ? BillMath::a($printedMaking) : $computed;
            if ($making <= 0) {
                $notes[] = 'the making of line '.$no;
            }
            $fill['totalmaking'] = $making > 0 ? $making : null;
        } else {
            $price = max(0, (float) ($p['price'] ?? 0));
            if ($price <= 0) {
                $notes[] = 'the amount of line '.$no;
            }
            $making = $price;
            $fill['subtotal'] = $price > 0 ? BillMath::a($price) : null;
        }

        $label = ($item !== null ? $item->item_code : 'item to pick').' — '.mb_substr($description, 0, 50).', '.$this->g($gross)
            .($purity > 0 ? ' at '.rtrim(rtrim(number_format($purity, 4), '0'), '.') : '')
            .($quantity > 0 ? ', '.$quantity.' pc' : '')
            .($wholesale ? ($making > 0 ? ', making '.$this->money($making) : '') : ($making > 0 ? ', '.$this->money($making) : ''));

        return ['no' => $no, 'label' => $label, 'gross' => $gross, 'pure' => $pure, 'making' => $making, 'fill' => $fill];
    }

    /** The invoice's printed totals against the sums of its lines (Laravel adds them up). */
    private function checkTotals(array $lines, array $printed, bool $wholesale, array &$checks): void
    {
        $gross = BillMath::w(array_sum(array_column($lines, 'gross')));
        $pure = BillMath::w(array_sum(array_column($lines, 'pure')));
        $making = BillMath::a(array_sum(array_column($lines, 'making')));

        $printedGross = (float) ($printed['gross_g'] ?? 0);
        if ($printedGross > 0 && abs($printedGross - $gross) > $this->weightTolerance($gross)) {
            $checks[] = 'total gross weight printed '.$this->g($printedGross).', but the lines add up to '.$this->g($gross);
        }
        $printedPure = (float) ($printed['pure_g'] ?? 0);
        if ($printedPure > 0 && abs($printedPure - $pure) > $this->weightTolerance($pure)) {
            $checks[] = 'total pure weight printed '.$this->g($printedPure).', but the lines come to '.$this->g($pure);
        }
        $printedMaking = (float) ($printed['making'] ?? 0);
        if ($wholesale && $printedMaking > 0 && abs($printedMaking - $making) > $this->amountTolerance($making)) {
            $checks[] = 'total making printed '.$this->money($printedMaking).', but the lines add up to '.$this->money($making);
        }
    }

    /**
     * Our item for a printed line: the item code the user gave, else the item of that karat whose
     * code / description shares the most words with the line. A tie or no match is left to the user.
     *
     * @return array{0: ?object, 1: string}
     */
    private function item(string $code, string $karat, string $description): array
    {
        $columns = ['id', 'item_code', 'description', 'karat', 'actual_purity', 'barcodeable', 'taxable'];
        if ($code !== '') {
            $item = DB::table('tbl_item')->whereRaw('LOWER(item_code) = ?', [mb_strtolower($code)])->first($columns);
            if ($item !== null) {
                return [$item, ''];
            }
        }

        $candidates = DB::table('tbl_item')->get($columns)
            ->filter(fn ($i) => $karat === '' || $this->karat((string) $i->karat, (float) $i->actual_purity) === $karat);
        $words = $this->words($description.' '.$code);
        if ($words === [] || $candidates->isEmpty()) {
            return [null, $candidates->isEmpty() ? 'no '.$karat.'K item exists' : 'pick it in the form'];
        }

        // most shared words first; among those, the item with the fewest other words ("22K Gold Earrings"
        // before "22K Gold (Necklace, Ring, Earrings)"), i.e. the highest share of words in common
        $scored = $candidates->map(function ($i) use ($words) {
            $own = $this->words($i->item_code.' '.$i->description);
            $i->score = count(array_filter($words, fn ($w) => in_array($w, $own, true)));
            $i->share = $i->score / max(1, count(array_unique([...$own, ...$words])));

            return $i;
        })->filter(fn ($i) => $i->score > 0)->sort(fn ($a, $b) => [$b->score, $b->share] <=> [$a->score, $a->share])->values();

        if ($scored->isEmpty()) {
            return [null, 'no item matches; '.$karat.'K items: '.$candidates->take(8)->pluck('item_code')->implode(', ')];
        }
        if ($scored->count() > 1 && $scored[0]->score === $scored[1]->score && abs($scored[0]->share - $scored[1]->share) < 1e-9) {
            return [null, 'several items match: '.$scored->filter(fn ($i) => $i->score === $scored[0]->score && abs($i->share - $scored[0]->share) < 1e-9)->take(6)->pluck('item_code')->implode(', ')];
        }

        return [$scored[0], ''];
    }

    /** "22K", "22", "22 kt" → "22"; else from the purity (0.916 → 22). */
    private function karat(string $karat, float $purity): string
    {
        if (preg_match('/(\d{1,2})(?!\d)/', $karat, $m) && (int) $m[1] > 0 && (int) $m[1] <= 24) {
            return (string) (int) $m[1];
        }
        $purity = $purity > 1 ? $purity / 1000 : $purity;

        return $purity > 0 ? (string) (int) round($purity * 24) : '';
    }

    /** @return array<int, string> the distinctive words of a text, singular */
    private function words(string $text): array
    {
        $words = [];
        foreach (preg_split('/[^\p{L}]+/u', mb_strtolower($text)) ?: [] as $word) {
            if (mb_strlen($word) < 3 || in_array($word, self::NOISE, true)) {
                continue;
            }
            // bangles → bangle, rings → ring (not "glass" → "glas")
            $words[] = preg_replace('/(?<=[a-z]{3})(?<!s)s$/', '', $word) ?? $word;
        }

        return array_values(array_unique($words));
    }

    /** Printed weights carry the invoice's own rounding: one unit of the last decimal per line, at least. */
    private function weightTolerance(float $weight): float
    {
        return max(2 / (10 ** BillMath::weightAccuracy()), $weight * 0.0005);
    }

    private function amountTolerance(float $amount): float
    {
        return max(1 / (10 ** BillMath::amountAccuracy()), $amount * 0.001);
    }

    private function g(float $weight): string
    {
        return BillMath::fmt($weight, BillMath::weightAccuracy()).' g';
    }

    private function money(float $amount): string
    {
        return BillMath::fmt($amount, BillMath::amountAccuracy());
    }
}
