<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyStatement;
use App\Models\User;
use App\Support\BalanceCache;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The printed party statement leaves out the gross weight: the panel print sheet
 * (/admin/print/party-statement/{party}) has no gross columns at all, and the Print button of the
 * classic page (/partystatement, DataTables) prints every visible column except the gross ones.
 * The pure weight, the amount and their balances stay, and every row still lines up with the header.
 * The screens keep their gross columns.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PartyStatementPrintTest.php
 */
class PartyStatementPrintTest extends TestCase
{
    use InsertsLegacyRows;

    /** A day the seeders leave empty, so the statement holds only this test's rows. */
    private const DAY = '2001-03-05';

    /** Gross and pure grams with digits no other figure of the sheet has. */
    private const GROSS = 12.345;

    private const PURE = 9.259;

    private int $party;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->actingAs(User::where('role', 1)->firstOrFail());

        $branch = $this->row('tbl_branch', ['name' => 'PSP Test Branch']);
        $this->party = $this->row('tbl_party', ['party_name' => 'PSP Party', 'branch' => $branch, 'currency' => 1, 'type' => 1]);
        $item = $this->row('tbl_item', ['karat' => '18', 'item_code' => 'PSP-ITEM', 'description' => 'PSP item', 'standard_purity' => 0.75, 'actual_purity' => 0.75, 'barcodeable' => 2]);

        // an unfixed metal sale (gold and making) and a payment (money)
        $invoice = $this->row('tbl_invoice', [
            'party' => $this->party, 'branch' => $branch, 'salesman' => 77, 'invoicetype' => 1, 'invoicetax' => 1,
            'currency' => 1, 'exchangerate' => 1, 'subtotal' => 100, 'totalmaking' => 100, 'total' => 105,
            'totalpweight' => self::PURE, 'totalgweight' => self::GROSS,
            'date' => self::DAY, 'created_at' => self::DAY.' 09:00:00',
        ]);
        $this->row('tbl_invoice_details', [
            'invoice_id' => $invoice, 'item_id' => $item, 'description' => 'PSP', 'quantity' => 1,
            'gweight' => self::GROSS, 'pweight' => self::PURE, 'subtotal' => 100, 'vat' => 5, 'total' => 105,
        ]);
        $this->row('tbl_transaction_currency', [
            'party' => $this->party, 'branch' => $branch, 'type' => 2, 'amount' => 30, 'currency' => 1,
            'date' => self::DAY, 'created_at' => self::DAY.' 10:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    public function test_the_panel_print_has_no_gross_weight_and_keeps_pure_weight_and_balances(): void
    {
        $data = PartyStatement::build($this->party, self::DAY, self::DAY);
        $weight = (int) $data['weight_accuracy'];
        $amount = (int) $data['amount_accuracy'];

        // the statement itself still carries the gross figures (the screen shows them)
        $this->assertEqualsWithDelta(self::GROSS, $data['balance'][6], 0.001);
        $this->assertEqualsWithDelta(self::PURE, $data['balance'][1], 0.001);

        $html = $this->get('/admin/print/party-statement/'.$this->party.'?fromdate='.self::DAY.'&todate='.self::DAY)
            ->assertOk()
            ->getContent();

        $table = $this->statementTable($html);
        $text = $table->textContent;

        $this->assertStringNotContainsString('Gross', $text);
        $this->assertStringNotContainsString(number_format(self::GROSS, $weight), $text);

        // the pure weight (sale row, its balance, the closing balance) and the amount balance stay
        $this->assertStringContainsString('Pure Weight (g)', $text);
        $this->assertGreaterThanOrEqual(3, substr_count($text, number_format(self::PURE, $weight)));
        $this->assertStringContainsString(number_format((float) $data['balance'][2], $amount), $text);

        // every row has as many cells as the header has columns (10: 4 + pure 3 + amount 3)
        $xpath = new DOMXPath($table->ownerDocument);
        $columns = $this->width($xpath->query('./thead/tr[1]/th', $table));
        $this->assertSame(10, $columns);
        $this->assertSame(6, $xpath->query('./thead/tr[2]/th', $table)->length);

        $rows = $xpath->query('./tbody/tr', $table);
        $this->assertSame(count($data['rows']), $rows->length);
        foreach ($rows as $row) {
            $this->assertSame($columns, $this->width($xpath->query('./td', $row)));
        }
        foreach ($xpath->query('./tfoot/tr', $table) as $row) {
            $this->assertSame($columns, $this->width($xpath->query('./th|./td', $row)));
        }
    }

    public function test_the_classic_print_button_leaves_out_the_gross_columns_the_screen_keeps(): void
    {
        $html = $this->get('/partystatement?id='.$this->party.'&fromdate=05/03/2001&todate=05/03/2001')
            ->assertOk()
            ->getContent();

        // on screen: the gross columns are still there, each marked as one the print leaves out
        foreach (['Gross Metal Debit', 'Gross Metal Credit', 'Gross Metal Balance'] as $label) {
            $this->assertStringContainsString('<th class="grosscol">'.$label.'</th>', $html);
        }
        $this->assertStringContainsString('<th>Pure Metal Balance</th>', $html);

        // the Print button prints the visible columns but the gross ones; the exports keep ':visible'
        $this->assertMatchesRegularExpression("/extend: 'print'[^}]*exportOptions: \\{columns: printcolumns\\}/", $html);
        $this->assertStringContainsString("return table.column(idx).visible() && !$(node).hasClass('grosscol');", $html);
        foreach (['copy', 'csv', 'excel', 'pdf'] as $export) {
            $this->assertMatchesRegularExpression("/extend: '{$export}'[^}]*exportOptions: \\{columns: ':visible'\\}/", $html);
        }

        // the screen rows still line up: 14 header cells, 14 cells in every body row
        $dom = $this->dom($html);
        $xpath = new DOMXPath($dom);
        $table = $xpath->query('//table[@id="statementtable"]')->item(0);
        $columns = $xpath->query('./thead/tr/th', $table)->length;
        $this->assertSame(14, $columns);
        foreach ($xpath->query('./tbody/tr', $table) as $row) {
            $this->assertSame($columns, $xpath->query('./td', $row)->length);
        }
    }

    // ------------------------------------------------------------------ helpers

    private function dom(string $html): DOMDocument
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();

        return $dom;
    }

    private function statementTable(string $html): DOMElement
    {
        $table = (new DOMXPath($this->dom($html)))->query('//table[contains(concat(" ", @class, " "), " statement ")]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $table);

        return $table;
    }

    /** The columns a row of cells spans (colspan counted). */
    private function width(\DOMNodeList $cells): int
    {
        $width = 0;
        foreach ($cells as $cell) {
            $width += max(1, (int) $cell->getAttribute('colspan'));
        }

        return $width;
    }
}
