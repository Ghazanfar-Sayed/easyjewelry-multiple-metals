<?php

namespace App\Console\Commands;

use App\Support\BalanceCache;
use App\Support\HedgeFixing;
use App\Support\Stones;
use App\Support\TaxCodeOverride;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * READ-ONLY review of the hedge fixings saved before App\Support\HedgeFixing: "Hedge" turns the document
 * to the other side at its rate, so a hedged Unfix purchase bill should carry a Buy fixing (type 0), a
 * hedged Fix one a Sell fixing (type 1, the legacy direction), a hedged Unfix sales invoice a Sell fixing
 * and a hedged Fix one a Buy fixing (the legacy direction), at a rate above 0 — one fixing, or one per
 * metal (tbl_fix_metal.metal_type_id). The old code raised the Fix direction on Unfix documents too (the
 * party's grams were doubled and its money turned the wrong way). A hedged document, Unfix or Fix, is taxed on
 * its making only, like any Unfix document (decisions 2026-11-28 / 2026-11-29): each line's VAT = the VAT rate
 * on its making, the total making = making + that VAT. A hedged Unfix one saved under the 2026-11-27 "taxed
 * like Fix" rule, or a hedged Fix one saved before 2026-11-29 (Fix VAT on the whole subtotal), carries the VAT
 * on the metal value too (its VAT — and total making — are too big) and is listed with the VAT it has and the
 * VAT on its making it gets when saved again. A hedged document's rounding is absorbed by its fixing
 * (decision 2026-11-30, App\Support\HedgeFixing::amount()): its fixing amount = total − total making, so the
 * party keeps the making + VAT exactly; one saved before that (fixing = subtotal − making, the rounding left
 * in the party's money: demo Bill #1 500,000.52 → 500,000.00) is listed with the amount it gets re-saved.
 *
 * Lists every hedged document (and every W/O Hedge document that still has a fixing) that breaks the
 * rule, with what the document and its fixing post to the party now and what they would post saved
 * again through the fixed pages, and the party's balance now and after. It never writes: outside a
 * test it reads inside a READ ONLY transaction that is rolled back.
 */
class HedgeAudit extends Command
{
    protected $signature = 'ej:hedge-audit {--branch= : only the documents of this branch}';

    protected $description = 'List hedged bills / invoices whose metal fixing goes the wrong way or is missing, or whose VAT includes the metal value, or whose rounding is outside the fixing (read-only)';

    public function handle(): int
    {
        $own = DB::transactionLevel() === 0;
        if ($own) {
            DB::statement('SET TRANSACTION READ ONLY');
            DB::beginTransaction();
        }

        try {
            BalanceCache::flush();
            $rows = array_merge($this->findings('bill'), $this->findings('invoice'));
        } finally {
            if ($own) {
                DB::rollBack();
            }
        }

        if ($rows === []) {
            $this->info('No hedged bill or invoice breaks the rule: every hedged document has its fixing in the right direction.');

            return self::SUCCESS;
        }

        $this->table(
            ['Document', 'Date', 'Branch', 'Party', 'Type', 'Grams', 'Rate (oz)', 'Fixing', 'Problem', 'Effect now (g / money)', 'Effect re-saved (g / money)', 'Party balance now → after (g / money)'],
            array_map(fn (array $row) => $row['cells'], $rows),
        );

        $counts = array_count_values(array_column($rows, 'problem'));
        $this->line('');
        $this->line(count($rows).' document(s) to review:');
        foreach ($counts as $problem => $count) {
            $this->line('  '.$count.' × '.$problem);
        }
        $this->line('Signs: grams / money > 0 = the party owes us. Nothing was changed: saving a document again on its edit page raises its fixing the new way (a hedged one needs a rate above 0).');

        return self::SUCCESS;
    }

    /** @return list<array{problem: string, cells: list<string>}> */
    private function findings(string $kind): array
    {
        $bill = $kind === 'bill';
        [$table, $typeColumn, $hedgeColumn, $link, $label] = $bill
            ? ['tbl_bill', 'billtype', 'billhedgetype', 'bill_id', 'Bill']
            : ['tbl_invoice', 'invoicetype', 'invoicehedgetype', 'invoice_id', 'Invoice'];

        $fixings = DB::table('tbl_fix_metal')->where($link, '>', 0)->orderBy('id')->get()->groupBy($link);
        $detailTable = $bill ? 'tbl_bill_details' : 'tbl_invoice_details';
        $vatRate = (float) cfg('vat_rate', 0);
        $documents = DB::table($table)
            ->where(fn ($q) => $q->where($hedgeColumn, HedgeFixing::HEDGE)->orWhereIn('id', $fixings->keys()->all()))
            ->when($this->option('branch'), fn ($q, $branch) => $q->where('branch', (int) $branch))
            ->orderBy('date')->orderBy('id')->get();

        $partyIds = $documents->pluck('party')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $names = DB::table('tbl_party')->whereIn('id', $partyIds)->pluck('party_name', 'id');
        $balances = $partyIds === [] ? [] : fetchpartbals($partyIds, '9999-12-31');

        $found = [];
        foreach ($documents as $document) {
            /** @var Collection<int, object> $own */
            $own = $fixings->get($document->id, collect());
            $type = (int) $document->{$typeColumn};
            $hedged = (int) $document->{$hedgeColumn} === HedgeFixing::HEDGE;
            // Unfix bill Buy, Fix bill Sell, Unfix invoice Sell, Fix invoice Buy
            $right = HedgeFixing::type($kind, $type);
            $name = ($type === HedgeFixing::FIX ? 'Fix' : 'Unfix').' + Hedge';
            // what the fixed pages store on a taxed hedged document (Unfix or Fix): each line's VAT on its making
            // only (none on a line without VAT), the total making = making + that VAT + the untaxed stones
            // (App\Support\MakingVat, App\Support\Stones)
            $ruleMaking = (float) $document->totalmaking;
            $ruleVat = (float) $document->vat;
            $lineCount = 1;
            if (HedgeFixing::vatOnMaking($type, $document->{$hedgeColumn}) && (int) $document->{$bill ? 'billtax' : 'invoicetax'} === 1) {
                $lines = DB::table($detailTable)->where($link, $document->id)->get(['totalmaking', 'vat', 'stone_value']);
                $ruleMaking = TaxCodeOverride::totalMaking($lines, (float) $document->subtotalmaking, true) + Stones::sum($lines);
                $lineCount = max(1, $lines->count());
                $ruleVat = (float) $lines->sum(fn ($l) => abs((float) $l->vat) >= 0.005 ? round((float) $l->totalmaking * $vatRate / 100, 2) : 0.0);
            }
            $vatOnMetal = abs($ruleMaking - (float) $document->totalmaking) >= 0.005 || abs($ruleVat - (float) $document->vat) >= 0.01 * $lineCount;
            // the fixing absorbs the rounding: amount = total − total making (HedgeFixing::amount()); saved again, the
            // total moves by the change of VAT and the total making becomes $ruleMaking
            $fixingAmount = round((float) $own->sum('amount'), 2);
            $wantAmount = HedgeFixing::amount($document->total, $document->totalmaking);
            $ruleAmount = HedgeFixing::amount((float) $document->total + $ruleVat - (float) $document->vat, $ruleMaking);
            $roundingOut = abs($fixingAmount - $wantAmount) >= 0.005;

            $problem = match (true) {
                ! $hedged => 'W/O Hedge but has a fixing',
                $own->isEmpty() => $name.' without a fixing',
                $own->contains(fn ($f) => (int) $f->type !== $right) => $name.', '.$this->typeName(HedgeFixing::opposite($right)).' fixing (should be '.$this->typeName($right).')',
                // one fixing per metal is right (a document with lines of several metals)
                $own->count() > 1 && $own->pluck('metal_type_id')->unique()->count() < $own->count() => $name.' with '.$own->count().' fixings',
                ! ((float) $document->metalozrate > 0) || ! ((float) $own->sum('amount') > 0) => $name.' at rate 0 (no price fixed)',
                $vatOnMetal => $type === HedgeFixing::FIX
                    ? 'Fix + Hedge with the VAT on the metal value (Fix VAT, before 2026-11-29)'
                    : 'Unfix + Hedge with the VAT on the metal value (2026-11-27 rule)',
                $roundingOut => $name.' with the rounding outside its fixing (amount '.$this->m($fixingAmount).', should be total − total making '.$this->m($wantAmount).')',
                default => null,
            };
            if ($problem === null) {
                continue;
            }

            [$docGrams, $docMoney] = $this->documentEffect($bill, $document);
            [$fixGrams, $fixMoney] = $own->reduce(fn (array $sum, $f) => [
                $sum[0] + ((int) $f->type === HedgeFixing::BUY ? 1 : -1) * (float) $f->pweight,
                $sum[1] + ((int) $f->type === HedgeFixing::BUY ? -1 : 1) * (float) $f->amount,
            ], [0.0, 0.0]);
            $now = [$docGrams + $fixGrams, $docMoney + $fixMoney];

            // saved again through the fixed pages: a hedged document = the document (its VAT on the making:
            // an Unfix one moves the party by its total making, a Fix one by its total, both by the change of
            // VAT) + its fixing the right way at total − total making (the rounding in the fixing); otherwise the
            // document alone (a hedge at rate 0 is refused until a rate is given)
            $reraise = $hedged && (float) $document->metalozrate > 0;
            $amount = $ruleAmount;
            $vatChange = $type === HedgeFixing::FIX ? $ruleVat - (float) $document->vat : $ruleMaking - (float) $document->totalmaking;
            $new = $reraise
                ? [$docGrams + ($right === HedgeFixing::BUY ? 1 : -1) * (float) $document->totalpweight,
                    $docMoney + ($bill ? -1 : 1) * $vatChange + ($right === HedgeFixing::BUY ? -1 : 1) * $amount]
                : [$docGrams, $docMoney];

            $balance = $balances[(int) $document->party] ?? [null, 0.0, 0.0];
            $after = [(float) $balance[1] + $new[0] - $now[0], (float) $balance[2] + $new[1] - $now[1]];

            $found[] = ['problem' => $problem, 'cells' => [
                $label.' #'.$document->id.(trim((string) ($document->{$bill ? 'billrefnumber' : 'invoicerefnumber'} ?? '')) !== '' ? ' ('.$document->{$bill ? 'billrefnumber' : 'invoicerefnumber'}.')' : ''),
                (string) $document->date,
                (string) $document->branch,
                '#'.$document->party.' '.($names[$document->party] ?? '?'),
                $type === HedgeFixing::FIX ? 'Fix' : ($type === HedgeFixing::UNFIX ? 'Unfix' : (string) $type),
                $this->g((float) $document->totalpweight),
                $this->m((float) $document->metalozrate),
                $own->isEmpty() ? '-' : $own->map(fn ($f) => '#'.$f->id.' '.$this->typeName((int) $f->type).' '.$this->g((float) $f->pweight).' g '.$this->m((float) $f->amount))->implode('; '),
                $problem.($vatOnMetal && str_contains($problem, 'VAT') ? ': VAT '.$this->m((float) $document->vat).' → '.$this->m($ruleVat)
                    .', total making '.$this->m((float) $document->totalmaking).' → '.$this->m($ruleMaking) : ''),
                $this->g($now[0]).' / '.$this->m($now[1]),
                ($reraise || ! $hedged ? '' : 'refused until a rate is given; W/O Hedge: ').$this->g($new[0]).' / '.$this->m($new[1]),
                $this->g((float) $balance[1]).' / '.$this->m((float) $balance[2]).' → '.$this->g($after[0]).' / '.$this->m($after[1]),
            ]];
        }

        return $found;
    }

    /** The document's own posting to its party, signed like PartyBalanceService (grams, money). */
    private function documentEffect(bool $bill, object $document): array
    {
        $sign = $bill ? -1 : 1;   // a bill: we owe the supplier; an invoice: the customer owes us
        $unfix = (int) ($bill ? $document->billtype : $document->invoicetype) === HedgeFixing::UNFIX;

        return $unfix
            ? [$sign * (float) $document->totalpweight, $sign * (float) $document->totalmaking]
            : [0.0, $sign * (float) $document->total];
    }

    private function typeName(int $type): string
    {
        return $type === HedgeFixing::BUY ? 'Buy' : 'Sell';
    }

    private function g(float $grams): string
    {
        return number_format($grams, 3);
    }

    private function m(float $money): string
    {
        return number_format($money, 2);
    }
}
