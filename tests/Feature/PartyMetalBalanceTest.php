<?php

namespace Tests\Feature;

use App\Services\MetalLedgerService;
use App\Services\MetalRates;
use App\Services\PartyBalanceService;
use App\Support\BalanceCache;
use App\Support\Metal;
use Illuminate\Support\Facades\DB;
use ReflectionProperty;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The metal balance of a party split by metal (PartyBalanceService::metalBalances() /
 * metalBalancesByCreator()): on a party that moved gold and silver every way the unfix balance
 * knows, the metals add up to the old lumped figure (fetchpartbal()[1]), each metal agrees with the
 * party column of its Trial Balance metal sheet, and the split by creator adds up to the split.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/PartyMetalBalanceTest.php
 */
class PartyMetalBalanceTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $silver;

    private int $party;

    private int $other;

    private int $shareholder;

    private int $userA;

    private int $userB;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'PMB Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'PMB Silver', 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $gold = $this->row('tbl_item', ['item_code' => 'PMB-GOLD', 'description' => 'PMB gold', 'karat' => '22', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'metal_type_id' => Metal::GOLD]);
        $silver = $this->row('tbl_item', ['item_code' => 'PMB-SILVER', 'description' => 'PMB silver', 'karat' => '925', 'standard_purity' => 0.925, 'actual_purity' => 0.925, 'metal_type_id' => $this->silver]);

        // two users, so the split by creator has something to split
        // (creator ids only: the split does not need the users to exist)
        [$this->userA, $this->userB] = [900001, 900002];

        $party = fn (string $name, array $extra = []) => $this->row('tbl_party', $extra + ['party_name' => $name, 'contact_number' => 'PMB-'.uniqid(), 'type' => 2, 'currency' => 1, 'branch' => $this->branch]);
        $this->shareholder = $party('PMB Shareholder');
        // a silver credit opening of 15 g (creditdebit 0 = credit: the company holds it for the party)
        $this->party = $party('PMB Party', ['metal_opening_balance' => 15, 'metal_opening_creditdebit' => 0, 'metal_opening_metal_type_id' => $this->silver, 'opening_editor' => $this->userA]);
        $this->other = $party('PMB Other');
        // a party whose silver debit opening of 4 g the shareholder takes the other side of
        $party('PMB Opened', ['metal_opening_balance' => 4, 'metal_opening_creditdebit' => 1, 'metal_opening_metal_type_id' => $this->silver, 'opening_from_party' => $this->shareholder, 'opening_editor' => $this->userB]);

        $doc = function (string $header, string $details, string $key, string $type, string $date, array $lines, float $total, int $creator) use ($gold, $silver) {
            $id = $this->row($header, [$type => 1, 'date' => $date, 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'totalpweight' => $total, 'totalgweight' => $total, 'branch' => $this->branch, 'creator' => $creator]);
            foreach ($lines as $item => $pweight) {
                $this->row($details, [$key => $id, 'item_id' => $item === 'gold' ? $gold : $silver, 'pweight' => $pweight, 'gweight' => $pweight, 'branch' => $this->branch]);
            }

            return $id;
        };

        // Unfix purchase 30 g gold + 70 g silver (the party is owed it)
        $bill = $doc('tbl_bill', 'tbl_bill_details', 'bill_id', 'billtype', '2026-03-01', ['gold' => 30, 'silver' => 70], 100, $this->userA);
        // Unfix sale 20 g gold + 5 g silver, the header 1 g heavier than its lines (that gram stays Gold)
        $doc('tbl_invoice', 'tbl_invoice_details', 'invoice_id', 'invoicetype', '2026-03-02', ['gold' => 20, 'silver' => 5], 26, $this->userB);
        // Unfix sales return of 2 g silver, Unfix purchase return of 3 g silver
        $doc('tbl_sales_return', 'tbl_sales_return_details', 'salesreturn_id', 'salesreturntype', '2026-03-03', ['silver' => 2], 2, $this->userA);
        $doc('tbl_purchase_return', 'tbl_purchase_return_details', 'purchasereturn_id', 'purchasereturntype', '2026-03-03', ['silver' => 3], 3, $this->userB);

        // metal received: 10 g silver; P2P: 6 g silver from this party to the other one
        $this->row('tbl_transaction_metal', ['type' => 2, 'date' => '2026-03-04', 'party' => $this->party, 'to_party' => 0, 'item_id' => $silver, 'pweight' => 10, 'gweight' => 10, 'branch' => $this->branch, 'creator' => $this->userA]);
        $this->row('tbl_transaction_metal', ['type' => 2, 'date' => '2026-03-04', 'party' => $this->party, 'to_party' => $this->other, 'item_id' => $silver, 'pweight' => 6, 'gweight' => 6, 'branch' => $this->branch, 'creator' => $this->userB]);

        $fixing = fn (int $type, float $pweight, int $metal, int $billId, int $creator) => $this->row('tbl_fix_metal', [
            'type' => $type, 'date' => '2026-03-05', 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1,
            'pweight' => $pweight, 'amount' => $pweight * 10, 'metal_type_id' => $metal, 'bill_id' => $billId, 'branch' => $this->branch, 'creator' => $creator,
        ]);
        // buy-fixing the whole bill (30 gold / 70 silver), a stand-alone silver sell of 50 g
        $fixing(0, 100, Metal::GOLD, $bill, $this->userA);
        $fixing(1, 50, $this->silver, 0, $this->userB);

        // a gold position (positions are Gold only): buy 1 oz
        $this->row('tbl_position', ['type' => 1, 'date' => '2026-03-06', 'party' => $this->party, 'quantity' => 1, 'metalozrate' => 2000, 'metal_type_id' => Metal::GOLD]);

        // a Metal Opening the shareholder brought in: 8 g silver
        $opening = $this->row('tbl_opening', ['date' => '2026-03-07', 'from_party' => $this->shareholder, 'branch' => $this->branch, 'creator' => $this->userA]);
        $this->row('tbl_opening_details', ['opening_id' => $opening, 'item_id' => $silver, 'pweight' => 8, 'gweight' => 8]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();
        (new ReflectionProperty(MetalRates::class, 'cache'))->setValue(null, null);

        parent::tearDown();
    }

    public function test_the_metals_add_up_to_the_lumped_balance(): void
    {
        $ids = [$this->party, $this->other, $this->shareholder];
        $lumped = PartyBalanceService::balances($ids);
        $split = PartyBalanceService::metalBalances($ids);

        foreach ($ids as $id) {
            $this->assertEqualsWithDelta($lumped[$id][1], array_sum($split[$id]), 1e-9, 'party '.$id);
            $this->assertArrayHasKey(Metal::GOLD, $split[$id]);
        }

        // silver: −15 opening − 70 bill + 5 sale − 2 sales return + 3 purchase return − 10 received
        //         − 6 P2P + 70 (its part of the bill's fixing) − 50 stand-alone sell fixing
        $silver = -15 - 70 + 5 - 2 + 3 - 10 - 6 + 70 - 50;
        $this->assertEqualsWithDelta($silver, $split[$this->party][$this->silver], 1e-9);
        // gold: − 30 bill + 21 sale (20 + the header's extra gram) + 30 fixing + 1 oz position
        $this->assertEqualsWithDelta(-30 + 21 + 30 + 31.1035, $split[$this->party][Metal::GOLD], 1e-9);

        // the other party got 6 g of silver through the P2P and owes it; no gold moved
        $this->assertEqualsWithDelta(6, $split[$this->other][$this->silver], 1e-9);
        $this->assertEqualsWithDelta(0, $split[$this->other][Metal::GOLD], 1e-9);

        // the shareholder: − 8 g of the Metal Opening, − 4 g of the party opening it is on the other side of
        $this->assertEqualsWithDelta(-12, $split[$this->shareholder][$this->silver], 1e-9);
        $this->assertEqualsWithDelta(0, $split[$this->shareholder][Metal::GOLD], 1e-9);

        // fetchpartbals() itself is unchanged
        $this->assertSame($lumped, fetchpartbals($ids));
    }

    public function test_each_metal_agrees_with_its_trial_balance_sheet(): void
    {
        $split = PartyBalanceService::metalBalances([$this->party, $this->other, $this->shareholder]);

        foreach ([Metal::GOLD, $this->silver] as $metal) {
            $sheet = (new MetalLedgerService)->build($metal, null, null, null);

            foreach ($split as $id => $metals) {
                // the sheet's party column is In − Out, the other way round to fetchpartbal()
                $in = 0.0;
                foreach ($sheet['rows'] as $row) {
                    if ((int) $row['party'] === $id) {
                        $in += $row['party_amount'];
                    }
                }
                $this->assertEqualsWithDelta(-$in, $metals[$metal] ?? 0.0, 1e-6, 'metal '.$metal.', party '.$id);
            }
        }
    }

    public function test_the_split_by_creator_adds_up(): void
    {
        $ids = [$this->party, $this->other, $this->shareholder];
        $split = PartyBalanceService::metalBalances($ids);
        $bycreator = PartyBalanceService::metalBalancesByCreator($ids);
        $lumped = PartyBalanceService::balancesByCreator($ids);

        foreach ($ids as $id) {
            foreach ([Metal::GOLD, $this->silver] as $metal) {
                $sum = array_sum(array_map(fn (array $metals) => $metals[$metal] ?? 0.0, $bycreator[$id]));
                $this->assertEqualsWithDelta($split[$id][$metal] ?? 0.0, $sum, 1e-9, 'metal '.$metal.', party '.$id);
            }

            // per creator, the metals add up to that creator's lumped figure
            foreach ($lumped[$id] as $cid => $balance) {
                $this->assertEqualsWithDelta($balance[1], array_sum($bycreator[$id][$cid] ?? []), 1e-9, 'creator '.$cid);
            }
        }

        // user A recorded the silver opening, the bill, the sales return, the receipt and the bill's fixing
        if ($this->userA !== $this->userB) {
            $this->assertEqualsWithDelta(-15 - 70 - 2 - 10 + 70, $bycreator[$this->party][$this->userA][$this->silver], 1e-9);
        }
    }

    public function test_gold_only_data_gives_the_lumped_figure_as_gold(): void
    {
        $ids = DB::table('tbl_party')->whereNotIn('id', [$this->party, $this->other, $this->shareholder])->orderByDesc('id')->limit(50)->pluck('id');
        $lumped = PartyBalanceService::balances($ids);

        foreach (PartyBalanceService::metalBalances($ids) as $id => $metals) {
            $this->assertEqualsWithDelta($lumped[$id][1], array_sum($metals), 1e-9);
        }
    }
}
