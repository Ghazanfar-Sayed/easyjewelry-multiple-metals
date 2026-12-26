<?php

namespace App\Services\Ai\Tools;

use App\Models\Account;
use App\Models\PartyType;
use App\Services\Ai\ResultStore;
use App\Services\Ai\Tabular;
use App\Services\FifoProfitService;
use App\Services\MetalRates;
use App\Services\PartyBalanceService;
use App\Services\TradingProfitService;
use App\Support\DailyReportMetals;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\VoidedDocument;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "How is the company doing?" in one call: the period's trading profit, FIFO profit, sales and
 * purchase counts, what parties owe / are owed, the bank and cash balances and today's metal rates.
 * Every figure is computed by Laravel (the services the report pages use); with a comparison
 * period the change and the % change are computed here too, so the model never does the sums. A
 * part the user's role may not see is left out and says so; a part that fails says it is unavailable.
 * Where more than one metal applies, every gram figure is one row per metal ("gross weight g (Gold)"),
 * never added across metals; a branch trading one metal gets the figures as before.
 */
class BusinessSummary extends Tool
{
    public function name(): string
    {
        return 'business_summary';
    }

    public function description(): string
    {
        return 'One overview of the company for a period: trading profit (gross / net, expenses, other income), FIFO profit, number and value of sales and purchases, receivables and payables of parties (positive party balance = the party owes the company), bank / cash balances and today\'s metal rates. Grams are given per metal (Gold, Silver …), never added across metals. Give compare_from / compare_to to get the same figures for another period with the change and % change already calculated. Start here for questions about the company\'s situation. Parts the user may not see are left out.';
    }

    protected function properties(): array
    {
        return [
            ...self::periodProperties(),
            'compare_from' => ['type' => 'string', 'description' => 'YYYY-MM-DD start of a period to compare with; "" = no comparison'],
            'compare_to' => ['type' => 'string', 'description' => 'YYYY-MM-DD end of that period; "" = no comparison'],
        ];
    }

    public function status(array $input): string
    {
        return 'Putting the company overview together…';
    }

    public function run(array $input, ToolContext $context): string
    {
        [$from, $to] = $context->period($input['from'] ?? null, $input['to'] ?? null);
        $branch = $context->branch(isset($input['branch']) ? (int) $input['branch'] : null);
        $title = 'Company overview '.$from.' to '.$to.($branch !== null ? ' (branch '.fetchbranchname($branch).')' : '');

        $current = $this->figures($from, $to, $branch);

        if (filled($input['compare_from'] ?? null) || filled($input['compare_to'] ?? null)) {
            [$cFrom, $cTo] = $context->period($input['compare_from'] ?? null, $input['compare_to'] ?? null);
            $other = $this->figures($cFrom, $cTo, $branch);
            $rows = [];
            foreach ($current as $key => [$part, $figure, $value]) {
                $before = $other[$key][2] ?? null;
                $change = is_numeric($value) && is_numeric($before) ? round((float) $value - (float) $before, 3) : null;
                $pct = $change !== null && (float) $before != 0.0 ? round(100 * $change / abs((float) $before), 1) : null;
                $rows[] = [$part, $figure, $value, $before, $change, $pct];
            }
            $result = $context->results->put($title.' compared with '.$cFrom.' to '.$cTo, 'summary', ['part', 'figure', 'value', 'compare_value', 'change', 'change_pct'], $rows);

            return ResultStore::preview($result, 80);
        }

        $result = $context->results->put($title, 'summary', ['part', 'figure', 'value'], array_values($current));

        return ResultStore::preview($result, 80);
    }

    /** @return array<string, array{0: string, 1: string, 2: mixed}> "part|figure" => row */
    private function figures(string $from, string $to, ?int $branch): array
    {
        $base = (string) fetchcurrencyabb(1);
        // more than one metal applies: grams per metal, never added across metals
        $split = count(Metal::options($branch)) > 1;
        $rows = [];
        $add = function (string $part, bool $allowed, callable $compute) use (&$rows): void {
            if (! $allowed) {
                $rows[$part.'|-'] = [$part, 'not shown', 'this user\'s role may not see it'];

                return;
            }
            try {
                foreach ($compute() as [$figure, $value]) {
                    $rows[$part.'|'.$figure] = [$part, $figure, is_float($value) ? round($value, 3) : $value];
                }
            } catch (Throwable $e) {
                report($e);
                $rows[$part.'|-'] = [$part, 'unavailable', mb_substr($e->getMessage(), 0, 120)];
            }
        };

        $add('profit ('.$base.')', RunReport::allowed('profit_and_loss'), function () use ($from, $to, $branch) {
            $summary = (new TradingProfitService)->summary($from, $to, $branch);
            $keep = ['gross_profit', 'net_profit', 'expenses', 'other_income', 'metal_margin', 'making_margin', 'sell.totals.total', 'buy.totals.total', 'metal_exchange.making', 'revaluation.making', 'purity_difference.pure', 'purity_difference.amount', 'position'];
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

        $add('fifo profit ('.$base.')', RunReport::allowed('fifo_profit'), function () use ($from, $to, $branch) {
            $out = [];
            foreach (Tabular::from((new FifoProfitService)->summary($from, $to, $branch))[0]['rows'] ?? [] as [$figure, $value]) {
                if (is_numeric($value) && ! str_contains($figure, 'rows')) {
                    $out[] = [$figure, (float) $value];
                }
            }

            return array_slice($out, 0, 12);
        });

        foreach ([
            'sales' => ['tbl_invoice', 'invoice.view'],
            'purchases' => ['tbl_bill', 'bill.view'],
            'sales returns' => ['tbl_sales_return', 'sales_return.view'],
            'purchase returns' => ['tbl_purchase_return', 'purchase_return.view'],
        ] as $part => [$table, $permission]) {
            $add($part, LegacyAccess::can($permission), function () use ($table, $from, $to, $branch, $base, $split) {
                // a voided document (kept under its number at zero) is not counted (decision 2026-11-18)
                $q = VoidedDocument::notVoided(DB::table($table))->whereBetween('date', [$from, $to]);
                Legacy::scope($q, 'branch', $branch);
                if (! Legacy::seesAllUsers()) {
                    $q->where('creator', Legacy::userId());
                }
                $grams = $split ? DailyReportMetals::totals(clone $q, ...self::DETAILS[$table], columns: ['totalgweight' => 'gweight', 'totalpweight' => 'pweight']) : [];
                $r = $q->selectRaw('count(*) as n, sum(subtotal * exchangerate) as value, sum(totalgweight) as g, sum(totalpweight) as p')->first();

                $out = [['documents', (int) $r->n], ["value before VAT ($base)", (float) $r->value]];
                if (! $split) {
                    return [...$out, ['gross weight g', (float) $r->g], ['pure weight g', (float) $r->p]];
                }

                // grams per metal, never added across metals
                foreach (self::perMetal(DailyReportMetals::column($grams, 'totalgweight')) as $metal => $g) {
                    $out[] = ["gross weight g ($metal)", $g];
                }
                foreach (self::perMetal(DailyReportMetals::column($grams, 'totalpweight')) as $metal => $g) {
                    $out[] = ["pure weight g ($metal)", $g];
                }

                return $out;
            });
        }

        $add('parties up to '.$to, RunReport::allowed('party_balances'), function () use ($to, $branch, $base, $split) {
            $q = DB::table('tbl_party')->whereIn('type', PartyType::regularIds());
            Legacy::scope($q, 'branch', $branch);
            $parties = $q->get(['id', 'currency'])->keyBy('id');
            $rates = DB::table('tbl_currency')->pluck('exchange_rate', 'id');
            $receivable = $payable = $metalOwed = $metalOwing = 0.0;
            $debtors = $creditors = 0;
            $owed = $owing = [];
            if ($split) {
                foreach (PartyBalanceService::metalBalances($parties->keys(), $to) as $balances) {
                    foreach ($balances as $metal => $grams) {
                        // as fetchpartbal()[1]: positive = the party owes the company that metal
                        $grams > 0 ? DailyReportMetals::add($owed, [$metal => $grams]) : DailyReportMetals::add($owing, [$metal => -$grams]);
                    }
                }
            }
            foreach (fetchpartbals($parties->keys(), $to) as $id => $balance) {
                $money = (float) $balance[2] * (float) ($rates[(int) ($parties[$id]->currency ?? 0)] ?? 1);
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

            $out = [
                ["receivable: parties owe the company ($base)", $receivable], ['parties that owe', $debtors],
                ["payable: the company owes parties ($base)", $payable], ['parties owed', $creditors],
            ];
            if (! $split) {
                return [...$out, ['pure metal parties owe the company g', $metalOwed], ['pure metal the company owes parties g', $metalOwing]];
            }

            // per metal, never added across metals
            foreach (self::perMetal($owed) as $metal => $g) {
                $out[] = ["pure $metal parties owe the company g", $g];
            }
            foreach (self::perMetal($owing) as $metal => $g) {
                $out[] = ["pure $metal the company owes parties g", $g];
            }

            return $out;
        });

        $add('bank / cash up to '.$to, RunReport::allowed('account_balances'), function () use ($to, $branch) {
            $q = DB::table('tbl_account')->whereIn('type', Account::MONEY_TYPES);
            Legacy::scope($q, 'branch', $branch);
            $out = [];
            foreach (fetchaccountbals($q->pluck('id'), null, $to) as $balance) {
                $out[] = [$balance[0].' ('.$balance[3].')', (float) $balance[1]];
            }

            return array_slice($out, 0, 20);
        });

        $add('metal rates today (per g)', true, function () {
            $out = array_map(fn ($k, $v) => [$k, (float) $v], array_keys(MetalRates::all()), MetalRates::all());
            // any other metal: its own rate, the price of one PURE gram (Metal::rate())
            foreach (Metal::all() as $id => $metal) {
                if ($id !== Metal::GOLD) {
                    $out[] = [$metal->name.' per pure g', (float) $metal->rate];
                }
            }

            return $out;
        });

        return $rows;
    }

    /** The tables of a document's lines: table => [lines table, the lines' document id column]. */
    private const DETAILS = [
        'tbl_invoice' => ['tbl_invoice_details', 'invoice_id'],
        'tbl_bill' => ['tbl_bill_details', 'bill_id'],
        'tbl_sales_return' => ['tbl_sales_return_details', 'salesreturn_id'],
        'tbl_purchase_return' => ['tbl_purchase_return_details', 'purchasereturn_id'],
    ];

    /**
     * Per-metal grams by metal name, Gold first: the metals with grams, Gold also at zero.
     *
     * @param  array<int, float>  $grams  metal id => grams
     * @return array<string, float>
     */
    private static function perMetal(array $grams): array
    {
        $out = [];
        foreach (DailyReportMetals::ordered($grams + [Metal::GOLD => 0.0]) as $id => $g) {
            if ($id === Metal::GOLD || round($g, 3) != 0) {
                $out[Metal::label($id)] = $g;
            }
        }

        return $out;
    }
}
