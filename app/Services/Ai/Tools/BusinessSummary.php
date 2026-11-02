<?php

namespace App\Services\Ai\Tools;

use App\Models\PartyType;
use App\Services\Ai\ResultStore;
use App\Services\Ai\Tabular;
use App\Services\FifoProfitService;
use App\Services\MetalRates;
use App\Services\TradingProfitService;
use App\Support\Legacy;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "How is the company doing?" in one call: the period's trading profit, FIFO profit, sales and
 * purchase counts, what parties owe / are owed, the bank and cash balances and today's metal rates.
 * Each part is computed by the service the report pages use; a part that fails is reported as
 * unavailable instead of failing the whole summary.
 */
class BusinessSummary extends Tool
{
    public function name(): string
    {
        return 'business_summary';
    }

    public function description(): string
    {
        return 'One overview of the company for a period: trading profit (gross / net, expenses, other income), FIFO profit, number and value of sales and purchases, receivables and payables of parties (positive party balance = the party owes the company), bank / cash balances and today\'s metal rates. Start here for questions about the company\'s situation.';
    }

    protected function properties(): array
    {
        return self::periodProperties();
    }

    public function status(array $input): string
    {
        return 'Putting the company overview together…';
    }

    public function run(array $input, ToolContext $context): string
    {
        [$from, $to] = $context->period($input['from'] ?? null, $input['to'] ?? null);
        $branch = $context->branch(isset($input['branch']) ? (int) $input['branch'] : null);
        $base = (string) fetchcurrencyabb(1);

        $rows = [];
        $add = function (string $part, callable $compute) use (&$rows): void {
            try {
                foreach ($compute() as [$figure, $value]) {
                    $rows[] = [$part, $figure, is_float($value) ? round($value, 3) : $value];
                }
            } catch (Throwable $e) {
                report($e);
                $rows[] = [$part, 'unavailable', mb_substr($e->getMessage(), 0, 120)];
            }
        };

        $add('profit ('.$base.')', function () use ($from, $to, $branch) {
            $summary = (new TradingProfitService)->summary($from, $to, $branch);
            $keep = ['gross_profit', 'net_profit', 'expenses', 'other_income', 'metal_margin', 'making_margin', 'sell.totals.total', 'buy.totals.total', 'metal_exchange.making', 'revaluation.making', 'position'];
            $out = [];
            foreach (Tabular::from($summary)[0]['rows'] ?? [] as [$figure, $value]) {
                foreach ($keep as $k) {
                    if ($figure === $k || str_starts_with($figure, $k.'.')) {
                        $out[] = [$figure, $value];
                    }
                }
            }

            return $out;
        });

        $add('fifo profit ('.$base.')', function () use ($from, $to, $branch) {
            $out = [];
            foreach (Tabular::from((new FifoProfitService)->summary($from, $to, $branch))[0]['rows'] ?? [] as [$figure, $value]) {
                if (is_numeric($value) && ! str_contains($figure, 'rows')) {
                    $out[] = [$figure, (float) $value];
                }
            }

            return array_slice($out, 0, 12);
        });

        foreach (['sales' => ['tbl_invoice', 'subtotal'], 'purchases' => ['tbl_bill', 'subtotal'], 'sales returns' => ['tbl_sales_return', 'subtotal'], 'purchase returns' => ['tbl_purchase_return', 'subtotal']] as $part => [$table, $amount]) {
            $add($part, function () use ($table, $amount, $from, $to, $branch, $base) {
                $q = DB::table($table)->whereBetween('date', [$from, $to]);
                Legacy::scope($q, 'branch', $branch);
                $r = $q->selectRaw("count(*) as n, sum($amount * exchangerate) as value, sum(totalgweight) as g, sum(totalpweight) as p")->first();

                return [['documents', (int) $r->n], ["value before VAT ($base)", (float) $r->value], ['gross weight g', (float) $r->g], ['pure weight g', (float) $r->p]];
            });
        }

        $add('parties up to '.$to, function () use ($to, $branch, $base) {
            $q = DB::table('tbl_party')->whereIn('type', PartyType::regularIds());
            Legacy::scope($q, 'branch', $branch);
            $parties = $q->get(['id', 'currency']);
            $rates = DB::table('tbl_currency')->pluck('exchange_rate', 'id');
            $receivable = $payable = $metalOwed = $metalOwing = 0.0;
            $debtors = $creditors = 0;
            foreach (fetchpartbals($parties->pluck('id'), $to) as $id => $balance) {
                $money = (float) $balance[2] * (float) ($rates[(int) $parties->firstWhere('id', $id)?->currency] ?? 1);
                $metal = (float) $balance[1];
                if ($money > 0.005) {
                    $receivable += $money;
                    $debtors++;
                } elseif ($money < -0.005) {
                    $payable -= $money;
                    $creditors++;
                }
                $metal > 0 ? $metalOwed += $metal : $metalOwing -= $metal;
            }

            return [
                ["receivable: parties owe the company ($base)", $receivable], ['parties that owe', $debtors],
                ["payable: the company owes parties ($base)", $payable], ['parties owed', $creditors],
                ['pure metal parties owe the company g', $metalOwed], ['pure metal the company owes parties g', $metalOwing],
            ];
        });

        $add('bank / cash up to '.$to, function () use ($to, $branch) {
            $q = DB::table('tbl_account')->where('type', 1);
            Legacy::scope($q, 'branch', $branch);
            $out = [];
            foreach (fetchaccountbals($q->pluck('id'), null, $to) as $balance) {
                $out[] = [$balance[0].' ('.$balance[3].')', (float) $balance[1]];
            }

            return array_slice($out, 0, 20);
        });

        $add('metal rates today (per g)', fn () => array_map(fn ($k, $v) => [$k, (float) $v], array_keys(MetalRates::all()), MetalRates::all()));

        $result = $context->results->put('Company overview '.$from.' to '.$to.($branch !== null ? ' (branch '.fetchbranchname($branch).')' : ''), 'summary', ['part', 'figure', 'value'], $rows);

        return ResultStore::preview($result, 80);
    }
}
