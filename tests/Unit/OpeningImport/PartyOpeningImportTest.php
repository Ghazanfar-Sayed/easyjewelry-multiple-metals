<?php

namespace Tests\Unit\OpeningImport;

use App\Services\OpeningImport\ImportPlanner;
use App\Services\OpeningImport\TrialBalanceReport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PHPUnit\Framework\TestCase;

/**
 * The old system's trial balance → party opening plan, on a SMALL synthetic report (never a client
 * file), without a database:
 * vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Unit/OpeningImport/PartyOpeningImportTest.php
 */
class PartyOpeningImportTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    /**
     * A balanced trial balance ($tweak may change an account before the totals are added up). Leaf: [code, name, aedDr, aedCr, goldDr, goldCr, silverDr, silverCr];
     * group: [code, name, [children]].
     */
    private function spec(): array
    {
        return [
            ['AST', 'ASSETS', [
                ['100000', 'FIXED ASSETS AT COST', [['FURN', 'FURNITURE', 1000]]],
                ['140000', 'ACCOUNT RECEIVABLES', [
                    ['140600', 'CREDIT CARDS RECEIVABLE', [['140901', 'VISA CARD', 50]]],
                    ['X/.,1', 'JOHN DOE', 500, 0, 0, 10],
                    ['CUST2', 'MARY JANE', 0, 200, 5, 0, 30],
                    ['ZERO1', 'NOBODY'],
                    ['DUST', 'DUSTY TRADER', 100, 0, 1.1368683772162E-13],
                ]],
                ['150000', 'CASH AND BANK BALANCES', [['150101', 'CASH ON HAND', 2000]]],
                ['170300', 'STAFF ADVANCES', [['S1', 'STAFF ALI', 40]]],
            ]],
            ['LIA', 'LIABILITIES', [
                ['210000', 'ACCOUNT PAYABLES', [
                    ['SUP1', 'GOLD SUPPLIER LLC', 0, 300, 0, 20],
                    ['210900', 'POST DATED CHEQUES ISSUED', 0, 100],
                    ['ACME2', 'ACME TRADING BRANCH 2, KABUL', 60],
                ]],
                ['240000', 'OTHER PAYABLES', [
                    ['270006', 'VAT PAYBLE A/c', 0, 70],
                    ['LAW1', 'LAWYERS & CO', 0, 80],
                ]],
            ]],
            ['CAP', 'CAPITAL', [['OWN1', 'OWNER CURRENT A/C', 0, 2010, 25]]],
            ['REV', 'REVENUE', [['400000', 'SALES', [['400110', 'GOLD JEWELLERY SALES', 0, 1000, 0, 0, 0, 30]]]]],
            ['EXP', 'EXPENSES', [['500300', 'STAFF OTHER BENEFITS', [['STAFF0001', 'STAFF ALLOWANCES A/C', 10]]]]],
        ];
    }

    /** The report rows as the old system prints them (header, groups, accounts, totals, Total, Difference). */
    private function rows(array $spec, ?callable $tweak = null): array
    {
        $rows = [
            [3 => 'ACME TRADING LLC'],
            [],
            [3 => 'Trial Balance Report'],
            [3 => 'As on Date:01/12/2026'],
            [4 => 'Report Type :With Grouping AccountType :AccountWise With Zero Balance :Yes Cal.Method :Normal'],
            [0 => 'Code', 1 => 'Description', 5 => 'FC Curr.', 6 => 'FC Amount', 7 => 'Amount In AED', 9 => 'Gold In GMS', 11 => 'Silver In GMS'],
            [7 => 'Debit', 8 => 'Credit', 9 => 'Debit', 10 => 'Credit', 11 => 'Debit', 12 => 'Credit'],
        ];
        $grand = array_fill(0, 6, 0.0);
        $walk = function (array $nodes) use (&$walk, &$rows, &$grand, $tweak): array {
            $sum = array_fill(0, 6, 0.0);
            foreach ($nodes as $node) {
                if (isset($node[2]) && is_array($node[2])) {
                    $rows[] = [0 => $node[0], 1 => $node[1]];
                    $sub = $walk($node[2]);
                    $rows[] = $this->figureRow([1 => 'Total '.$node[1]], $sub);
                    foreach ($sub as $i => $v) {
                        $sum[$i] += $v;
                    }

                    continue;
                }
                $node = $tweak ? $tweak($node) : $node;
                $figures = array_pad(array_slice($node, 2), 6, 0.0);
                foreach ($figures as $i => $v) {
                    $sum[$i] += $v;
                    $grand[$i] += $v;
                }
                $rows[] = $this->figureRow([0 => $node[0], 1 => $node[1], 5 => 'AED'], $figures);
            }

            return $sum;
        };
        $walk($spec);
        $rows[] = [1 => 'Total', 7 => $grand[0], 8 => -$grand[1], 9 => $grand[2], 10 => -$grand[3], 11 => $grand[4], 12 => -$grand[5]];
        $rows[] = [1 => 'Difference', 7 => 0, 8 => 0, 9 => 0, 10 => 0, 11 => 0, 12 => 0];

        return $rows;
    }

    private function figureRow(array $row, array $figures): array
    {
        foreach ($figures as $i => $v) {
            if ($v != 0) {
                $row[7 + $i] = $v;
            }
        }

        return $row;
    }

    /** Write the rows to a real .xls (BIFF8, as the old system exports) and read it back. */
    private function report(?callable $tweak = null): TrialBalanceReport
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        foreach ($this->rows($this->spec(), $tweak) as $r => $row) {
            foreach ($row as $c => $value) {
                $sheet->setCellValue([$c + 1, $r + 1], $value);
            }
        }
        $file = tempnam(sys_get_temp_dir(), 'tb').'.xls';
        $this->files[] = $file;
        (new Xls($book))->save($file);

        return TrialBalanceReport::fromFile($file);
    }

    private function party(array $plan, string $oldCode): ?array
    {
        foreach ($plan['parties'] as $party) {
            if ($party['old_code'] === $oldCode) {
                return $party;
            }
        }

        return null;
    }

    public function test_the_parser_reads_groups_accounts_totals_and_header(): void
    {
        $tb = $this->report();

        $this->assertSame('ACME TRADING LLC', $tb->company);
        $this->assertSame('2026-12-01', $tb->asOn);
        $this->assertTrue($tb->withZero);
        $this->assertSame([], $tb->warnings, 'every printed group total agrees with its accounts');
        $this->assertSame(['AST', 'LIA', 'CAP', 'REV', 'EXP'], array_map(fn ($id) => $tb->nodes[$id]['code'], $tb->roots));
        $this->assertCount(16, $tb->leaves());

        $codes = $tb->leafByCode();
        $this->assertSame('140000', $tb->nodes[$tb->nodes[$codes['X/.,1']]['parent']]['code']);
        $this->assertSame('LIA', $tb->topCode($codes['SUP1']));
        $this->assertSame(-10.0, $tb->net($codes['X/.,1'], 'gold'));
        $this->assertSame(0.0, $tb->net($codes['DUST'], 'gold'), 'floating-point dust reads as 0');
        $this->assertSame(['dr' => 3760.0, 'cr' => 3760.0], $tb->grandTotal['aed'], 'the grand total\'s negative Credit is read as a Credit');
    }

    public function test_a_group_row_without_its_total_is_read_as_an_account(): void
    {
        $tb = (new TrialBalanceReport)->parse([
            1 => [0 => 'Code', 1 => 'Description'],
            2 => [7 => 'Debit'],
            3 => [0 => 'AST', 1 => 'ASSETS'],
            4 => [0 => 'ODD1', 1 => 'PRINTED WITHOUT CURRENCY'],
            5 => [0 => 'A1', 1 => 'CASH', 5 => 'AED', 7 => 10.0],
            6 => [1 => 'Total ASSETS', 7 => 10.0],
        ]);

        $odd = $tb->leafByCode()['ODD1'] ?? null;
        $this->assertNotNull($odd);
        $this->assertSame('leaf', $tb->nodes[$odd]['kind']);
        $this->assertSame($tb->roots[0], $tb->nodes[$tb->leafByCode()['A1']]['parent'], 'its "children" move up to the real group');
        $this->assertNotEmpty($tb->warnings);
    }

    public function test_the_planner_tells_parties_from_accounts(): void
    {
        $plan = (new ImportPlanner($this->report(), null, ['party_types' => ['Customers' => 7], 'metal_types' => ['Gold' => 1]]))->plan();

        $this->assertEqualsCanonicalizing(['X/.,1', 'CUST2', 'DUST', 'SUP1', 'ACME2', 'LAW1'], array_column($plan['parties'], 'old_code'));
        $this->assertSame('customer', $this->party($plan, 'CUST2')['role']);
        $this->assertSame('supplier', $this->party($plan, 'SUP1')['role']);
        $this->assertSame('other_payable', $this->party($plan, 'LAW1')['role']);
        $this->assertSame('intercompany', $this->party($plan, 'ACME2')['role'], 'named like the company: a branch / sister company');
        $this->assertNull($this->party($plan, 'ZERO1'), 'no balance, no party unless asked');

        $excluded = array_column($plan['excluded']['in_party_groups'], 'role', 'code');
        $this->assertSame('account', $excluded['140901'], 'a card inside receivables is an account');
        $this->assertSame('account', $excluded['210900'], 'post dated cheques are an account');
        $this->assertSame('account', $excluded['270006'], 'VAT is an account');
        $this->assertSame('staff', $excluded['S1'], 'staff are not imported by default');
        $this->assertArrayNotHasKey('STAFF0001', $excluded, 'an expense group named STAFF is never a party ledger');
        $this->assertSame(['AST' => 2, 'CAP' => 1, 'REV' => 1, 'EXP' => 1], $plan['excluded']['other_rows_with_balance_by_top_group']);

        $types = array_column($plan['party_types'], null, 'name');
        $this->assertTrue($types['Customers']['exists']);
        $this->assertFalse($types['Suppliers']['exists']);

        $zero = (new ImportPlanner($this->report(), null, ['zero_parties' => true]))->plan();
        $this->assertNotNull($this->party($zero, 'ZERO1'));
        $staff = (new ImportPlanner($this->report(), null, ['include_roles' => ['staff']]))->plan();
        $this->assertSame(['S1'], array_column($staff['parties'], 'old_code'));
    }

    public function test_openings_are_encoded_the_way_tbl_party_keeps_them_and_garbled_codes_cleaned(): void
    {
        $plan = (new ImportPlanner($this->report()))->plan();

        $john = $this->party($plan, 'X/.,1');
        $this->assertTrue($john['code_cleaned']);
        $this->assertSame('JOHN001', $john['code']);
        $this->assertStringContainsString('X/.,1', $john['description'], 'the old code is kept');
        $this->assertSame(500.0, $john['opening']['currency_opening_balance']);
        $this->assertSame(1, $john['opening']['currency_opening_creditdebit'], 'owes us: debit');
        $this->assertSame(10.0, $john['opening']['metal_opening_balance']);
        $this->assertSame(0, $john['opening']['metal_opening_creditdebit'], 'we owe the gold: credit');
        $this->assertSame('Gold', $john['opening']['metal_opening_metal']);

        $sup = $this->party($plan, 'SUP1');
        $this->assertFalse($sup['code_cleaned']);
        $this->assertSame(0, $sup['opening']['currency_opening_creditdebit']);

        $dust = $this->party($plan, 'DUST');
        $this->assertNull($dust['opening']['metal_opening_metal'], 'dust is no metal opening');

        $used = ['JOHN001' => true];
        $this->assertSame(['JOHN002', true], ImportPlanner::cleanCode('A B', 'JOHN SMITH', $used), 'a clean code is never used twice');
        $this->assertSame(['ABC-1', false], ImportPlanner::cleanCode('ABC-1', 'X', $used));
        $this->assertSame(['ITEM001', true], ImportPlanner::cleanCode('-PL', 'ITEM', $used), 'no leading / trailing dash');
    }

    public function test_a_party_with_two_metals_is_reported_and_fails_the_check(): void
    {
        $plan = (new ImportPlanner($this->report()))->plan();

        $mary = $this->party($plan, 'CUST2');
        $this->assertSame('Gold', $mary['opening']['metal_opening_metal']);
        $this->assertNotEmpty($mary['problems']);
        $this->assertNotEmpty(array_filter($plan['questions'], fn ($q) => str_contains($q, 'MARY JANE')));
        $this->assertFalse($plan['check']['ok'], 'her silver cannot be opened, so the silver totals differ');

        $silver = array_column($plan['check']['parties_by_group'], 'silver', 'group')['140000 ACCOUNT RECEIVABLES'];
        $this->assertSame(30.0, $silver['file_dr']);
        $this->assertSame(0.0, $silver['app_dr']);
    }

    public function test_the_check_passes_on_a_balanced_report_and_ties_to_the_printed_totals(): void
    {
        // Mary's silver taken out of the file, the sales silver with it: every party holds one metal
        $tb = $this->report(fn (array $node) => in_array($node[0], ['CUST2', '400110'], true) ? array_slice($node, 0, 6) : $node);
        $plan = (new ImportPlanner($tb, null, ['metal_types' => ['Gold' => 1]]))->plan();

        $this->assertTrue($plan['check']['ok']);
        $total = $plan['check']['parties_total'];
        $this->assertSame($total['file'], $total['app']);
        $this->assertSame(['dr' => 660.0, 'cr' => 580.0], $total['app']['aed']);
        $this->assertSame(['dr' => 5.0, 'cr' => 30.0], $total['app']['gold']);
        $this->assertSame(['aed' => -80.0, 'gold' => 25.0, 'silver' => 0.0], $plan['check']['shareholder_from_side'], 'the shareholder takes the other side');

        $groups = array_column($plan['check']['report_group_totals'], null, 'group');
        $this->assertTrue($groups['210000 ACCOUNT PAYABLES']['aed']['ok']);
        $this->assertSame(100.0, $groups['210000 ACCOUNT PAYABLES']['aed']['left_out_cr'], 'the PDC row is what the parties leave of the group');
        $this->assertSame([], $plan['questions']);
    }

    public function test_short_and_detailed_reports_are_reconciled(): void
    {
        $detailed = $this->report();
        $short = $this->report(fn (array $node) => $node[0] === 'SUP1' ? ['SUP1', 'GOLD SUPPLIER LLC', 0, 301, 0, 20] : $node);

        $plan = (new ImportPlanner($detailed, $short))->plan();

        $this->assertTrue($plan['reconcile_short_vs_detailed']['checked']);
        $this->assertNotEmpty(array_filter($plan['reconcile_short_vs_detailed']['differences'], fn ($d) => str_contains($d, 'SUP1')));
    }
}
