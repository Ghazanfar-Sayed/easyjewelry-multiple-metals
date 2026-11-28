<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyBalances;
use App\Filament\Pages\Reports\PartyStatement;
use App\Models\User;
use App\Services\PartyBalanceService;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Party Balances, both UIs: the "Last change" column (when the party's balance was last saved,
 * PartyBalanceService::lastChanges()), the Statement button of every row and Print.
 *
 * A branch trading Gold and "PBL Silver". PBL TIMED has an invoice saved 20/11 09:15 and a bill dated 25/11,
 * saved 25/11 10:42 and edited 26/11 16:05; PBL DATED only a position (no time column) dated 22/11; PBL
 * QUIET nothing at all.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/PartyBalancesLastChangePrintTest.php
 */
class PartyBalancesLastChangePrintTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $silver;

    private int $timed;

    private int $dated;

    private int $quiet;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'PBL Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'PBL Silver', 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $party = fn (string $name) => $this->row('tbl_party', ['party_name' => $name, 'contact_number' => 'PBL-'.$name, 'type' => 2, 'currency' => 1, 'branch' => $this->branch]);
        $this->timed = $party('PBL TIMED');
        $this->dated = $party('PBL DATED');
        $this->quiet = $party('PBL QUIET');

        $this->row('tbl_invoice', ['invoicetype' => 2, 'date' => '2026-11-20', 'party' => $this->timed, 'currency' => 1, 'exchangerate' => 1, 'total' => 100, 'branch' => $this->branch,
            'created_at' => '2026-11-20 09:15:00', 'edited_at' => null]);
        $this->row('tbl_bill', ['billtype' => 2, 'date' => '2026-11-25', 'party' => $this->timed, 'currency' => 1, 'exchangerate' => 1, 'total' => 40, 'branch' => $this->branch,
            'created_at' => '2026-11-25 10:42:00', 'edited_at' => '2026-11-26 16:05:00']);
        $this->row('tbl_position', ['type' => 1, 'date' => '2026-11-22', 'party' => $this->dated, 'quantity' => 1, 'metalozrate' => 2000]);

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->admin->branch = $this->branch;
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();
        LegacyAccess::flush();

        parent::tearDown();
    }

    /** The report's own table (id="table") of the Classic page. */
    private function classicTable(string $url): string
    {
        $html = (string) $this->get($url)->assertOk()->getContent();
        $start = strpos($html, 'id="table"');
        $this->assertNotFalse($start, 'the report table');

        return substr($html, $start, strpos($html, '</table>', $start) - $start);
    }

    /** The <tr> of a party in a Classic table. */
    private function classicRow(string $table, string $party): string
    {
        $this->assertSame(1, preg_match('~<tr class="ej-pb-row[^"]*">((?:(?!</tr>).)*'.preg_quote($party, '~').'(?:(?!</tr>).)*)</tr>~s', $table, $m), $party.' is listed');

        return $m[1];
    }

    public function test_the_last_change_is_the_latest_saved_entry_of_each_party(): void
    {
        $changes = PartyBalanceService::lastChanges([$this->timed, $this->dated, $this->quiet]);
        // the bill's edit beats its creation and the older invoice
        $this->assertSame(['at' => '2026-11-26 16:05:00', 'timed' => true], $changes[$this->timed]);
        // a position has no time: its date
        $this->assertSame(['at' => '2026-11-22 00:00:00', 'timed' => false], $changes[$this->dated]);
        $this->assertArrayNotHasKey($this->quiet, $changes, 'no entry, no change');

        // as of a To date: only the entries the balance counts (the bill of 25/11 is later)
        $this->assertSame(['at' => '2026-11-20 09:15:00', 'timed' => true], PartyBalanceService::lastChanges([$this->timed], '21/11/2026')[$this->timed]);
        $this->assertSame([], PartyBalanceService::lastChanges([$this->dated], '2026-11-21'));

        // the party's own opening: its last saved audit
        DB::table('tbl_party')->where('id', $this->quiet)->update(['currency_opening_balance' => 10, 'currency_opening_creditdebit' => 1, 'opening_edit_date' => '2026-11-10']);
        $this->assertSame(['at' => '2026-11-10 00:00:00', 'timed' => false], PartyBalanceService::lastChanges([$this->quiet])[$this->quiet]);
        DB::table('tbl_party_opening_audit')->insert(['party_id' => $this->quiet, 'action' => 'Edited', 'user_id' => 1, 'branch' => $this->branch, 'event_at' => '2026-11-27 08:30:00',
            'opening_date' => '2026-11-10', 'contact_number' => '', 'party_name' => 'PBL QUIET', 'total' => 10, 'currency_abb' => 'AED', 'summary' => '', 'changes_json' => '[]', 'snapshot_json' => '{}', 'previous_json' => '{}']);
        $this->assertSame(['at' => '2026-11-27 08:30:00', 'timed' => true], PartyBalanceService::lastChanges([$this->quiet])[$this->quiet]);
    }

    public function test_the_classic_page_shows_and_sorts_the_last_change(): void
    {
        $table = $this->classicTable('/partybalances?showzero=1');
        $this->assertMatchesRegularExpression('~<th>Currency Balance</th>\s*<th>Last change</th>~', $table);

        $timed = $this->classicRow($table, 'PBL TIMED');
        $this->assertStringContainsString('data-order="2026-11-26 16:05:00">26/Nov/2026 04:05 PM</td>', $timed);
        $this->assertStringContainsString('data-order="2026-11-22 00:00:00">22/Nov/2026</td>', $this->classicRow($table, 'PBL DATED'));
        $this->assertStringContainsString('data-order="">—</td>', $this->classicRow($table, 'PBL QUIET'));

        // the To date filter: the balance as of 21/11, its last change too
        $this->assertStringContainsString('20/Nov/2026 09:15 AM', $this->classicRow($this->classicTable('/partybalances?showzero=1&todate=21/11/2026'), 'PBL TIMED'));

        // exported, sortable column; the GRAND TOTAL has an empty cell under it
        $html = (string) $this->get('/partybalances?showzero=1')->getContent();
        $this->assertStringContainsString('var columns = [0,1,2,3,4,5];', $html);
        $this->assertStringContainsString('var lastchange = 5;', $html);
        $this->assertMatchesRegularExpression('~<tfoot>\s*<tr>\s*<th></th>\s*<th>GRAND TOTAL</th>(?:\s*<th>[^<]*<b>[^<]*</b></th>){3}\s*<th></th>\s*<th class="ej-pb-actions-col"></th>\s*</tr>~', $table);
    }

    public function test_the_filament_page_shows_and_sorts_the_last_change(): void
    {
        $page = Livewire::test(PartyBalances::class, ['filters' => ['showzero' => true]])
            ->assertSeeInOrder(['Currency Balance', 'Last change'])
            ->assertSee('26/Nov/2026 04:05 PM')
            ->assertSee('22/Nov/2026')
            ->assertSee('—');

        // newest first, nothing saved last; the GRAND TOTAL stays the last row
        $page->call('sortTable', 'last_change', 'desc')
            ->assertSet('tableSort', 'last_change:desc')
            ->assertSeeInOrder(['PBL TIMED', 'PBL DATED', 'PBL QUIET', 'Grand total']);
        $page->call('sortTable', 'last_change', 'asc')
            ->assertSeeInOrder(['PBL QUIET', 'PBL DATED', 'PBL TIMED', 'Grand total']);

        Livewire::test(PartyBalances::class, ['filters' => ['showzero' => true, 'todate' => '2026-11-21']])
            ->assertSee('20/Nov/2026 09:15 AM')
            ->assertDontSee('26/Nov/2026 04:05 PM');

        // the export carries it, the total row an empty cell
        $csv = base64_decode(Livewire::test(PartyBalances::class, ['filters' => ['showzero' => true]])->callAction('exportCsv')->effects['download']['content']);
        $this->assertStringContainsString('"Currency Balance","Last change"', $csv);
        $this->assertStringContainsString('"26/Nov/2026 04:05 PM"', $csv);
    }

    public function test_every_row_opens_its_statement_with_the_report_dates_and_tab(): void
    {
        $table = $this->classicTable('/partybalances?showzero=1&fromdate=01/11/2026&todate=30/11/2026&metal=gold');
        $url = e(url('/partystatement').'?'.http_build_query(['id' => $this->timed, 'fromdate' => '01/11/2026', 'todate' => '30/11/2026', 'metal' => 'gold']));
        $timed = $this->classicRow($table, 'PBL TIMED');
        $this->assertStringContainsString('<a class="ej-pb-btn ej-pb-btn--secondary" href="'.$url.'" aria-label="Statement of PBL TIMED">Statement</a>', $timed);
        // the party's name links there too
        $this->assertStringContainsString('<a class="ej-pb-party" href="'.$url.'">PBL TIMED</a>', $timed);
        // a settled row: Statement where View Ledger was
        $quiet = $this->classicRow($table, 'PBL QUIET');
        $this->assertStringContainsString('>Statement</a>', $quiet);
        $this->assertStringNotContainsString('View Ledger', $quiet);
        // the metal tab stays on the statement's metal tab
        $this->assertStringContainsString('metal=gold', $quiet);

        $filament = PartyStatement::getUrl(['party' => $this->dated, 'fromdate' => '2026-11-01', 'todate' => '2026-11-30', 'metal' => 'metal-'.$this->silver]);
        Livewire::withQueryParams(['metal' => 'metal-'.$this->silver])
            ->test(PartyBalances::class, ['filters' => ['showzero' => true, 'fromdate' => '2026-11-01', 'todate' => '2026-11-30']])
            ->assertSeeHtml('href="'.e($filament).'"')
            ->assertSeeInOrder(['PBL DATED', 'Statement'])
            ->assertDontSee('View Ledger');

        // a role that may open Party Balances but not the statement: no Statement button
        $role = $this->row('tbl_role', ['name' => 'PBL balances only', 'allowedurls' => 'partybalances.php']);
        LegacyAccess::flush();
        $clerk = $this->admin->replicate();
        $clerk->forceFill(['username' => 'pbl-clerk', 'useremail' => 'pbl-clerk@example.com', 'role' => $role, 'branch' => $this->branch, 'password' => bcrypt('x')])->save();
        $this->actingAs($clerk);
        $this->assertStringNotContainsString('>Statement</a>', $this->classicTable('/partybalances?showzero=1'));
        Livewire::test(PartyBalances::class, ['filters' => ['showzero' => true]])
            ->assertSee('PBL TIMED')
            ->assertDontSeeHtml('aria-label="Statement of')
            ->assertDontSee('Statement');
    }

    public function test_print_shows_the_report_with_its_header_and_without_the_buttons(): void
    {
        // Classic: Print (the toolbar button, and Ctrl+P) prints the page with the print header
        $html = (string) $this->get('/partybalances?showzero=1&todate=30/11/2026&metal=metal-'.$this->silver)->assertOk()->getContent();
        $this->assertStringContainsString("text: 'Print'", $html);
        $this->assertStringContainsString('window.print()', $html);
        $this->assertStringNotContainsString("extend: 'print'", $html, 'the DataTables print window is replaced by the page print');
        $head = substr($html, strpos($html, 'class="ej-pb-print-head"'), 1200);
        $this->assertStringContainsString((string) cfg('company_name'), $head);
        $this->assertStringContainsString('Party Balances — PBL Silver', $head);
        $this->assertStringContainsString('Tab: PBL Silver', $head);
        $this->assertStringContainsString('As of 30/Nov/2026', $head);
        $this->assertStringContainsString('Zero balances shown', $head);
        // the table, Last change and the GRAND TOTAL are what is printed
        $this->assertStringContainsString('<th>Last change</th>', $html);
        $this->assertStringContainsString('GRAND TOTAL', $html);

        // the print rules: no chrome, filters, tabs, summary, buttons, row actions or chips; the header shown
        $css = (string) file_get_contents(public_path('css/ej-party-balances.css'));
        $print = substr($css, strrpos($css, '@media print'));
        foreach (['.ej-pb-actions', '.ej-pb-actions-col', '.dt-buttons', '.ej-pb-summary', '.metal-tabs', '.ej-pb-chip', '.ej-pb-filters', '.main-sidebar', '.fi-header'] as $hidden) {
            $this->assertStringContainsString($hidden, $print);
        }
        $this->assertStringContainsString('.ej-pb-print-head { display: block;', $print);
        $this->assertStringContainsString(".ej-pb-amt--pay .ej-pb-num::before { content: '-'; }", $print);

        // Filament: the Print header action carries the tab, the filters and the sort
        $page = Livewire::withQueryParams(['metal' => 'metal-'.$this->silver])
            ->test(PartyBalances::class, ['filters' => ['showzero' => true, 'todate' => '2026-11-30']])
            ->call('sortTable', 'last_change', 'desc')
            ->assertActionVisible('print')
            ->assertActionHasLabel('print', 'Print');
        $printUrl = $page->instance()->printUrl();
        $this->assertStringStartsWith(PartyBalances::getUrl().'?print=1', $printUrl);
        parse_str((string) parse_url($printUrl, PHP_URL_QUERY), $query);
        $this->assertSame('1', $query['filters']['showzero']);
        $this->assertStringStartsWith('2026-11-30', $query['filters']['todate']);
        $this->assertSame('metal-'.$this->silver, $query['metal']);
        $this->assertSame('last_change:desc', $query['sort']);

        // the print page itself: opens the dialog, has the header, the table with its totals, the sort kept
        $sheet = (string) $this->get($printUrl)->assertOk()->getContent();
        $this->assertStringContainsString('window.print()', $sheet);
        $this->assertStringContainsString('class="ej-pb-print-head"', $sheet);
        $this->assertStringContainsString('Party Balances — PBL Silver', $sheet);
        $this->assertStringContainsString('As of 30/Nov/2026', $sheet);
        $this->assertStringContainsString('Last change', $sheet);
        $this->assertStringContainsString('Grand total', $sheet);
        $this->assertLessThan(strpos($sheet, 'PBL QUIET'), strpos($sheet, 'PBL TIMED'), 'printed in the sort of the page');
        // the screen parts around the table are marked never to print
        $this->assertStringContainsString('ej-no-print', $sheet);
    }

    public function test_the_metal_tabs_keep_the_new_column(): void
    {
        $silver = $this->classicTable('/partybalances?showzero=1&metal=metal-'.$this->silver);
        $this->assertMatchesRegularExpression('~<th>PBL Silver Balance</th>\s*<th>Currency Balance</th>\s*<th>Last change</th>~', $silver);
        $this->assertStringContainsString('26/Nov/2026 04:05 PM', $silver);

        $all = $this->classicTable('/partybalances?showzero=1');
        $this->assertMatchesRegularExpression('~<th>Gold Balance \(g\)</th>\s*<th>PBL Silver Balance \(g\)</th>\s*<th>Currency Balance</th>\s*<th>Last change</th>~', $all);

        Livewire::withQueryParams(['metal' => 'gold'])
            ->test(PartyBalances::class, ['filters' => ['showzero' => true]])
            ->assertSee('Party Balances — Gold')
            ->assertSeeInOrder(['Gold Balance', 'Currency Balance', 'Last change'])
            ->assertSee('26/Nov/2026 04:05 PM');
    }
}
