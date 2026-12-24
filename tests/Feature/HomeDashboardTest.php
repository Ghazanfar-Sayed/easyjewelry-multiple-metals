<?php

namespace Tests\Feature;

use App\Filament\Pages\BranchStock;
use App\Filament\Pages\DailyReport\Received;
use App\Filament\Pages\DailyReport\Sales;
use App\Filament\Pages\GeneralSettings;
use App\Filament\Pages\Home;
use App\Filament\Pages\Insights;
use App\Filament\Pages\Reports\BalanceSheet;
use App\Filament\Pages\Reports\ChartOfAccounts;
use App\Filament\Pages\Reports\GeneralLedger;
use App\Filament\Pages\Reports\MakingCost;
use App\Filament\Pages\Reports\NonBarcodeStockByPurity;
use App\Filament\Pages\Reports\TradingProfitAndLoss;
use App\Filament\Pages\Reports\TrialBalance;
use App\Filament\Pages\Reports\VatReturn;
use App\Filament\Pages\TransferMetal;
use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\BankTransfers\BankTransferResource;
use App\Filament\Resources\Barcodes\BarcodeResource;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Items\ItemResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\MetalStocktakings\MetalStocktakingResource;
use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Resources\PurchaseFixings\PurchaseFixingResource;
use App\Filament\Resources\TransactionCurrencies\Pages\ListTransactionCurrencies;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Resources\TransactionMetals\Pages\ListTransactionMetals;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Filament\Widgets\Home\AlertsReminders;
use App\Filament\Widgets\Home\CashBank;
use App\Filament\Widgets\Home\GoldStock;
use App\Filament\Widgets\Home\TodayActivity;
use App\Models\Role;
use App\Models\User;
use App\Services\HomeDashboard;
use App\Services\MetalRates;
use App\Support\BalanceCache;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\QuickActions;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The home page of both UIs (the Vendor / Customer / Bank / Metal / Inventory / Company Centers and the "+ New" menu,
 * App\Support\QuickActions) and its Insights tab (App\Services\HomeDashboard): permissions, branch
 * rule, and figures equal to the reports they summarise.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/HomeDashboardTest.php
 */
class HomeDashboardTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $otherBranch;

    private int $party;

    private User $admin;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        config(['legacy.branch_limit' => 100]);

        $this->today = date('Y-m-d');
        $this->branch = $this->row('tbl_branch', ['name' => 'Home Test Branch']);
        $this->otherBranch = $this->row('tbl_branch', ['name' => 'Home Test Other Branch']);
        $type = $this->row('tbl_party_type', ['name' => 'Home Test Type']);
        $this->party = $this->row('tbl_party', ['party_name' => 'Home Test Party', 'type' => $type, 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0501112223']);

        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    private function user(string $name, int $role, int $branch = 0): User
    {
        return User::create([
            'username' => $name, 'useremail' => $name.'@example.test', 'password' => Hash::make('secret'),
            'role' => $role, 'branch' => $branch, 'deleted' => 0, 'last_activity' => now(),
            'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);
    }

    /** A role that may open these pages and has these permissions, and a user of it. */
    private function lowUser(string $pages, array $permissions, int $branch = 0): User
    {
        $role = Role::create(['name' => 'Home test role '.uniqid(), 'allowedurls' => $pages]);
        foreach ($permissions as $permission) {
            DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => $permission]);
        }

        return $this->user('home.'.uniqid(), (int) $role->id, $branch);
    }

    // ------------------------------------------------------------------ QuickActions

    public function test_admin_gets_every_action_in_both_uis(): void
    {
        foreach ([QuickActions::CLASSIC, QuickActions::FILAMENT] as $ui) {
            $this->assertSame(array_keys(QuickActions::definitions()), array_keys(QuickActions::items($ui)), $ui);
            $this->assertSame(QuickActions::GROUPS, array_keys(QuickActions::menu($ui)), $ui);
            $centers = QuickActions::centers($ui);
            $this->assertSame(['vendors', 'customers', 'banking', 'metal', 'inventory', 'company'], array_keys($centers), $ui);
            $this->assertSame(['bill', 'pay'], array_column($centers['vendors']['flow'], 'key'), $ui);
            $this->assertSame(['billwholesale', 'paymetal', 'purchasereturn', 'fixbills', 'bills', 'suppliers', 'supplierbalances'], array_column($centers['vendors']['extras'], 'key'), $ui);
            $this->assertSame(['invoice', 'receive'], array_column($centers['customers']['flow'], 'key'), $ui);
            $this->assertSame(['invoicewholesale', 'salesreturn', 'fixing', 'purchasefixing', 'fixinvoices', 'fixings', 'purchasefixings', 'currencytransactions', 'metaltransactions',
                'party', 'invoices', 'customers', 'partybalances'], array_column($centers['customers']['extras'], 'key'), $ui);
            $this->assertSame(['expense', 'income', 'transfer', 'journal'], array_column($centers['banking']['flow'], 'key'), $ui);
            $this->assertSame(['viewtransfers', 'viewcheques', 'incomes', 'viewjournals', 'account', 'viewaccounts', 'bankaccounts', 'chartofaccounts', 'dailyreport'],
                array_column($centers['banking']['extras'], 'key'), $ui);
            $this->assertSame(['opening', 'fixing', 'revaluation'], array_column($centers['metal']['flow'], 'key'), $ui);
            $this->assertSame(['exchange', 'fixings', 'fixingreport', 'metalposition'], array_column($centers['metal']['extras'], 'key'), $ui);
            $this->assertSame(['item', 'transfermetal', 'stocktaking'], array_column($centers['inventory']['flow'], 'key'), $ui);
            $this->assertSame(['items', 'barcodes', 'branchstock', 'stockledger', 'stockmovement', 'stockaging', 'stockbypurity', 'makingcost'], array_column($centers['inventory']['extras'], 'key'), $ui);
            $this->assertSame(['pnl', 'balancesheet', 'vatreturn'], array_column($centers['company']['flow'], 'key'), $ui);
            $this->assertSame(['trialbalance', 'generalledger', 'transactionsearch', 'reminder', 'settings'], array_column($centers['company']['extras'], 'key'), $ui);
            $this->assertFalse($centers['metal']['arrows'] || $centers['inventory']['arrows'] || $centers['company']['arrows'], $ui);
            $this->assertNotNull($centers['customers']['url'], $ui);
            $this->assertNotNull($centers['metal']['url'], $ui);
            $this->assertNotNull($centers['inventory']['url'], $ui);
            $this->assertNull($centers['company']['url'], $ui); // no report center page
            // the centers' lists and reports never reach the "+ New" menu
            foreach (['dailyreport', 'transfermetal', 'stocktaking', 'pnl', 'settings'] as $key) {
                $this->assertArrayNotHasKey($key, QuickActions::items($ui), $ui.' '.$key);
            }
        }

        // the new centers open the same pages as the sidebars
        $urls = fn (string $ui) => array_column(array_merge(...array_values(array_map(fn ($c) => [...$c['flow'], ...$c['extras']], QuickActions::centers($ui)))), null, 'key');
        $classic = $urls(QuickActions::CLASSIC);
        $branch = (int) Legacy::visibleBranches()->first()->id;
        foreach (['fixings' => '/viewfixings', 'fixingreport' => '/fixingreport', 'metalposition' => '/profitandlosssheet', 'items' => '/viewitems',
            'barcodes' => '/viewbarcodes', 'branchstock' => '/branch?branch='.$branch, 'stockledger' => '/stockledger', 'stockmovement' => '/stockmovement', 'stockaging' => '/stockaging',
            'stockbypurity' => '/nonbarcodestockbypurity', 'makingcost' => '/makingcostreport',
            'stocktaking' => '/newstocktaking?branch=0', 'pnl' => '/tradingprofitandloss', 'balancesheet' => '/balancesheet1', 'vatreturn' => '/vatreturn',
            'trialbalance' => '/trialbalance', 'generalledger' => '/generalledger', 'transactionsearch' => '/transactionsearch', 'settings' => '/generalset'] as $key => $path) {
            $this->assertSame(url($path), $classic[$key]['url'], $key);
        }
        $this->assertSame('transfermetlamodal', $classic['transfermetal']['modal']);
        $this->assertSame('additemmodal', $classic['item']['modal']);
        $this->assertSame('addremindermodal', $classic['reminder']['modal']);
        $filament = $urls(QuickActions::FILAMENT);
        foreach (['fixings' => FixMetalResource::getUrl('index'), 'items' => ItemResource::getUrl('index'), 'barcodes' => BarcodeResource::getUrl('index'),
            'branchstock' => BranchStock::getUrl(['branch' => $branch]), 'transfermetal' => TransferMetal::getUrl(), 'stocktaking' => MetalStocktakingResource::getUrl('create'),
            'pnl' => TradingProfitAndLoss::getUrl(), 'balancesheet' => BalanceSheet::getUrl(), 'vatreturn' => VatReturn::getUrl(),
            'trialbalance' => TrialBalance::getUrl(), 'generalledger' => GeneralLedger::getUrl(), 'settings' => GeneralSettings::getUrl(),
            'stockbypurity' => NonBarcodeStockByPurity::getUrl(), 'makingcost' => MakingCost::getUrl()] as $key => $url) {
            $this->assertSame($url, $filament[$key]['url'], $key);
            $this->assertNull($filament[$key]['modal'], $key);
        }

        $classic = array_column(QuickActions::centers(QuickActions::CLASSIC)['banking']['extras'], null, 'key');
        $this->assertStringEndsWith('/chartofaccounts?accounttype=1', $classic['bankaccounts']['url']);
        $vendor = fn (string $ui) => array_column(QuickActions::centers($ui)['vendors']['extras'], null, 'key');
        $this->assertStringEndsWith('/purchasereportfixbills', $vendor(QuickActions::CLASSIC)['fixbills']['url']);
        $this->assertStringContainsString('tab=fixinvoices', $vendor(QuickActions::FILAMENT)['fixbills']['url']);

        // Vendor Center: Enter Bill Wholesale, Pay Supplier Metal (type preset to Pay), View Bills (both UIs)
        $this->assertStringContainsString('/enterbillwholesale?branch=', $vendor(QuickActions::CLASSIC)['billwholesale']['url']);
        $this->assertStringEndsWith('/entertransactionm?type=1', $vendor(QuickActions::CLASSIC)['paymetal']['url']);
        $this->assertStringEndsWith('/viewbills', $vendor(QuickActions::CLASSIC)['bills']['url']);
        $this->assertSame(BillResource::getUrl('create-wholesale'), $vendor(QuickActions::FILAMENT)['billwholesale']['url']);
        $this->assertSame(TransactionMetalResource::getUrl('index', ['action' => 'create', 'actionArguments' => ['type' => 1]]), $vendor(QuickActions::FILAMENT)['paymetal']['url']);
        $this->assertSame(BillResource::getUrl('index'), $vendor(QuickActions::FILAMENT)['bills']['url']);
        $this->get('/entertransactionm?type=1')->assertOk()->assertSee('<option value="1" selected>Pay</option>', false);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        // the branch step first (a user of every branch), then the form with the type preset to Pay
        $branch = (int) DB::table('tbl_branch')->min('id');
        Livewire::test(ListTransactionMetals::class)->mountAction('create', ['type' => 1])
            ->call('chooseBranch', $branch)
            ->assertSet('mountedActions.0.data.type', 1)
            ->assertSet('mountedActions.0.data.branch', $branch);

        // Customer Center fixing: new Fixing, the fix / unfix invoices report, the fixings list (both UIs)
        $customer = fn (string $ui) => array_column(QuickActions::centers($ui)['customers']['extras'], null, 'key');
        $this->assertStringEndsWith('/fixmetal', strtok((string) $customer(QuickActions::CLASSIC)['fixing']['url'], '?'));
        $this->assertStringEndsWith('/salesreportfixinvoices', $customer(QuickActions::CLASSIC)['fixinvoices']['url']);
        $this->assertStringEndsWith('/viewfixings', $customer(QuickActions::CLASSIC)['fixings']['url']);
        $this->assertSame(FixMetalResource::createUrl(), $customer(QuickActions::FILAMENT)['fixing']['url']);
        $this->assertStringContainsString('tab=fixinvoices', $customer(QuickActions::FILAMENT)['fixinvoices']['url']);
        $this->assertStringContainsString('/admin/reports/sales', $customer(QuickActions::FILAMENT)['fixinvoices']['url']);
        $this->assertSame(FixMetalResource::getUrl('index'), $customer(QuickActions::FILAMENT)['fixings']['url']);

        // Receive payment / Pay supplier preset the Enter Transaction type in both UIs
        $classic = QuickActions::items(QuickActions::CLASSIC);
        $this->assertStringContainsString('/entertransactionc?branch=0&type=2', $classic['receive']['url']);
        $this->assertStringContainsString('type=1', $classic['pay']['url']);
        $this->assertSame('addpartymodal', $classic['party']['modal']);
        $this->assertStringContainsString('actionArguments%5Btype%5D=2', QuickActions::items(QuickActions::FILAMENT)['receive']['url']);
    }

    public function test_receive_payment_and_pay_supplier_open_enter_transaction_with_the_type_set(): void
    {
        $this->get('/entertransactionc?branch=0&type=2')->assertOk()->assertSee('<option value="2" selected', false);
        $this->get('/entertransactionc?branch=0&type=1')->assertOk()->assertSee('<option value="1" selected', false);
        $this->get('/entertransactionc?branch=0')->assertOk()->assertSee('<option value="" disabled selected', false);

        // the panel reads ?action=create&actionArguments[type]=2 and mounts the action with it (wire:init);
        // a user of every branch picks the branch first, and the type survives that step
        $page = Livewire::withQueryParams(['action' => 'create', 'actionArguments' => ['type' => 2]])
            ->test(ListTransactionCurrencies::class);
        $this->assertEquals(['type' => 2], $page->get('defaultActionArguments'));
        $page->mountAction('create', ['type' => 2])->assertActionMounted('chooseBranch');
        $page->call('chooseBranch', $this->branch)->assertActionMounted('create');
        $this->assertSame(2, (int) $page->get('mountedActions.0.data.type'));
        $this->assertSame($this->branch, (int) $page->get('mountedActions.0.data.branch'));
    }

    public function test_a_role_without_a_permission_does_not_get_that_action_and_empty_groups_are_hidden(): void
    {
        $this->actingAs($this->lowUser('createinvoice.php,viewinvoices.php', ['invoice.view', 'invoice.create', 'party.create']));

        // Classic opens Add Party as a modal (party.create); the panel's create page also needs the
        // party list (PartyResource::canAccess(): viewparties), which this role lacks
        foreach ([QuickActions::CLASSIC => ['Customers', 'Other'], QuickActions::FILAMENT => ['Customers']] as $ui => $groups) {
            $items = QuickActions::items($ui);
            $this->assertArrayHasKey('invoice', $items, $ui);
            $this->assertArrayNotHasKey('bill', $items, $ui);
            $this->assertArrayNotHasKey('journal', $items, $ui);
            $this->assertSame($groups, array_keys(QuickActions::menu($ui)), $ui);
            $this->assertSame(['invoice'], array_column(QuickActions::menu($ui)['Customers'], 'key'), $ui);
            // the home page: the Customer Center with Create Invoice only, the other centers hidden
            $centers = QuickActions::centers($ui);
            $this->assertSame(['customers'], array_keys($centers), $ui);
            $this->assertSame(['invoice'], array_column($centers['customers']['flow'], 'key'), $ui);
            // View Invoices (viewinvoices.php); Add Party only in Classic, as above
            $this->assertSame($ui === QuickActions::CLASSIC ? ['party', 'invoices'] : ['invoices'], array_column($centers['customers']['extras'], 'key'), $ui);
            $this->assertNull($centers['customers']['url'], $ui); // may not open the parties list
        }

        // in the Classic navbar of any page too
        $html = (string) $this->get('/home')->assertOk()->getContent();
        $this->assertStringContainsString('ej-quicknew-btn', $html);
        $this->assertStringContainsString('/createinvoice?branch=0', $html);
        $this->assertStringNotContainsString('/enterbill?branch=0', $html);
        $this->assertStringNotContainsString('>Suppliers<', $html);
    }

    public function test_the_metal_inventory_and_company_centers_show_only_what_the_role_may_open(): void
    {
        // a branch user: items (+ Add Item), the fixing report, the VAT return and the balance sheet page
        $this->actingAs($this->lowUser('viewitems.php,fixingreport.php,vatreport.php,balancesheet1.php,branch.php', ['item.create'], $this->branch));

        foreach ([QuickActions::CLASSIC, QuickActions::FILAMENT] as $ui) {
            $centers = QuickActions::centers($ui);
            $this->assertSame(['metal', 'inventory', 'company'], array_keys($centers), $ui);
            $this->assertSame([], $centers['metal']['flow'], $ui);
            $this->assertSame(['fixingreport'], array_column($centers['metal']['extras'], 'key'), $ui);
            $this->assertNull($centers['metal']['url'], $ui); // may not open the fixings list
            $this->assertSame(['item'], array_column($centers['inventory']['flow'], 'key'), $ui);
            // Stock Ledger is allowed by viewitems.php; Branch Stock opens the user's own branch
            $this->assertSame(['items', 'branchstock', 'stockledger', 'stockmovement'], array_column($centers['inventory']['extras'], 'key'), $ui);
            $this->assertStringContainsString('branch='.$this->branch, $centers['inventory']['extras'][1]['url'], $ui);
            $this->assertNotNull($centers['inventory']['url'], $ui);
            // the Balance Sheet is for a user of every branch only (Classic sidebar) / administrators (panel)
            $this->assertSame(['vatreturn'], array_column($centers['company']['flow'], 'key'), $ui);
            $this->assertSame([], $centers['company']['extras'], $ui);
        }

        $html = (string) $this->get('/home')->assertOk()->getContent();
        $this->assertStringContainsString('Inventory Center', $html);
        $this->assertStringContainsString('data-target="#additemmodal"', $html);
        $this->assertStringContainsString(url('/vatreturn'), $html);
        $this->assertStringNotContainsString(url('/balancesheet1'), $html);
        $this->assertStringNotContainsString('#transfermetlamodal"', substr($html, strpos($html, 'ej-hcs')));
        $this->get('/admin')->assertOk()->assertSee(['Metal Center', 'Inventory Center', 'Company Center', 'Fixing Report', 'VAT Return'])
            ->assertDontSee(['Vendor Center', 'Trial Balance', 'Transfer Metal']);
    }

    public function test_the_inventory_center_hides_stock_by_purity_and_making_cost_from_a_role_without_their_pages(): void
    {
        // without the two report pages (page.nonbarcodestockbypurity / page.makingcostreport): the Inventory Center is there, the two icons are not
        $this->actingAs($this->lowUser('viewitems.php,stockaging.php', []));
        foreach ([QuickActions::CLASSIC, QuickActions::FILAMENT] as $ui) {
            $this->assertSame(['items', 'stockledger', 'stockmovement', 'stockaging'], array_column(QuickActions::centers($ui)['inventory']['extras'], 'key'), $ui);
        }
        $html = (string) $this->get('/home')->assertOk()->getContent();
        $this->assertStringContainsString('Inventory Center', $html);
        $this->assertStringNotContainsString(url('/nonbarcodestockbypurity'), $html);
        $this->assertStringNotContainsString(url('/makingcostreport'), $html);
        $this->get('/admin')->assertOk()->assertSee('Inventory Center')
            ->assertDontSee([NonBarcodeStockByPurity::getUrl(), MakingCost::getUrl()]);
    }

    /** One user per test: the panel logs out a request whose session belongs to another user. */
    public function test_the_inventory_center_shows_stock_by_purity_and_making_cost_to_a_role_with_their_pages(): void
    {
        // with them (page.nonbarcodestockbypurity / page.makingcostreport): both, after Stock Aging
        $this->actingAs($this->lowUser('viewitems.php,stockaging.php,nonbarcodestockbypurity.php,makingcostreport.php', []));
        foreach ([QuickActions::CLASSIC, QuickActions::FILAMENT] as $ui) {
            $extras = array_column(QuickActions::centers($ui)['inventory']['extras'], null, 'key');
            $this->assertSame(['items', 'stockledger', 'stockmovement', 'stockaging', 'stockbypurity', 'makingcost'], array_keys($extras), $ui);
            $this->assertSame(['Stock by Purity', 'Making Cost'], [$extras['stockbypurity']['label'], $extras['makingcost']['label']], $ui);
            $this->assertSame($ui === QuickActions::FILAMENT ? ['heroicon-o-square-3-stack-3d', 'heroicon-o-wrench-screwdriver'] : ['fas fa-layer-group', 'fas fa-hammer'],
                [$extras['stockbypurity']['icon'], $extras['makingcost']['icon']], $ui);
        }
        $html = (string) $this->get('/home')->assertOk()->getContent();
        $this->assertStringContainsString(url('/nonbarcodestockbypurity'), $html);
        $this->assertStringContainsString(url('/makingcostreport'), $html);
        $this->get('/admin')->assertOk()->assertSee([NonBarcodeStockByPurity::getUrl(), MakingCost::getUrl(), 'Stock by Purity']);
        $this->get('/nonbarcodestockbypurity')->assertOk();
        $this->get('/makingcostreport')->assertOk();
    }

    public function test_a_role_with_none_of_their_pages_does_not_get_the_new_centers(): void
    {
        $this->actingAs($this->lowUser('viewbills.php,enterbill.php', []));

        foreach ([QuickActions::CLASSIC, QuickActions::FILAMENT] as $ui) {
            $centers = QuickActions::centers($ui);
            $this->assertArrayNotHasKey('metal', $centers, $ui);
            $this->assertArrayNotHasKey('inventory', $centers, $ui);
            $this->assertArrayNotHasKey('company', $centers, $ui);
        }

        // Find Transactions alone (allowed by viewparties.php in Classic) brings the Company Center back
        $this->actingAs($this->lowUser('viewparties.php', []));
        $this->assertSame(['transactionsearch'], array_column(QuickActions::centers(QuickActions::CLASSIC)['company']['extras'], 'key'));
        $this->assertSame(['transactionsearch'], array_column(QuickActions::centers(QuickActions::FILAMENT)['company']['extras'], 'key'));
    }

    public function test_the_customer_center_links_wholesale_invoice_view_invoices_add_party_and_metal_transactions(): void
    {
        $item = fn (string $ui, string $key) => array_column(QuickActions::centers($ui)['customers']['extras'] ?? [], null, 'key')[$key] ?? null;

        // the super admin: the sidebar's pages in Classic (Add Party as its global modal), the panel's pages
        $this->assertSame(url('/createinvoicewholesale').'?branch=0', $item(QuickActions::CLASSIC, 'invoicewholesale')['url']);
        $this->assertSame(url('/viewinvoices'), $item(QuickActions::CLASSIC, 'invoices')['url']);
        $this->assertSame(url('/viewtransactionsm'), $item(QuickActions::CLASSIC, 'metaltransactions')['url']);
        $this->assertSame('addpartymodal', $item(QuickActions::CLASSIC, 'party')['modal']);
        $this->assertNull($item(QuickActions::CLASSIC, 'party')['url']);
        $filament = [
            'invoicewholesale' => InvoiceResource::getUrl('create-wholesale'), 'invoices' => InvoiceResource::getUrl('index'),
            'metaltransactions' => TransactionMetalResource::getUrl('index'), 'party' => PartyResource::getUrl('create'),
        ];
        foreach ($filament as $key => $url) {
            $this->assertSame($url, $item(QuickActions::FILAMENT, $key)['url'], $key);
        }

        // drawn in the Customer Center of both home pages, and every target opens
        $html = (string) $this->get('/home')->assertOk()->getContent();
        $card = substr($html, strpos($html, 'ej-hc-customers'));
        $card = substr($card, 0, strpos($card, '</section>'));
        foreach (['Wholesale Invoice', 'View Invoices', 'Add Party', 'Metal Transactions', 'href="'.url('/createinvoicewholesale').'?branch=0"',
            'href="'.url('/viewinvoices').'"', 'href="'.url('/viewtransactionsm').'"', 'data-target="#addpartymodal"'] as $needle) {
            $this->assertStringContainsString($needle, $card);
        }
        $this->assertStringContainsString('id="addpartymodal"', $html);
        $this->get('/admin')->assertOk()->assertSee(['Wholesale Invoice', 'View Invoices', 'Add Party', 'Metal Transactions', ...array_values($filament)]);
        foreach (['/createinvoicewholesale?branch=0', '/viewinvoices', '/viewtransactionsm', ...array_values($filament)] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_the_bank_center_links_add_account_and_view_accounts(): void
    {
        $item = fn (string $ui, string $key) => array_column(QuickActions::centers($ui)['banking']['extras'] ?? [], null, 'key')[$key] ?? null;

        // the super admin: the sidebar's Accounts > Add Account modal and View Accounts in Classic, the panel's pages
        $this->assertSame('addaccountmodal', $item(QuickActions::CLASSIC, 'account')['modal']);
        $this->assertNull($item(QuickActions::CLASSIC, 'account')['url']);
        $this->assertSame(url('/viewaccounts'), $item(QuickActions::CLASSIC, 'viewaccounts')['url']);
        $this->assertSame(AccountResource::getUrl('create'), $item(QuickActions::FILAMENT, 'account')['url']);
        $this->assertSame(AccountResource::getUrl('index'), $item(QuickActions::FILAMENT, 'viewaccounts')['url']);

        $html = (string) $this->get('/home')->assertOk()->getContent();
        $card = substr($html, strpos($html, 'ej-hc-banking'));
        $card = substr($card, 0, strpos($card, '</section>'));
        foreach (['Add Account', 'View Accounts', 'data-target="#addaccountmodal"', 'href="'.url('/viewaccounts').'"'] as $needle) {
            $this->assertStringContainsString($needle, $card);
        }
        $this->assertStringContainsString('id="addaccountmodal"', $html);
        $this->get('/admin')->assertOk()->assertSee(['Add Account', 'View Accounts', AccountResource::getUrl('create'), AccountResource::getUrl('index')]);
        foreach (['/viewaccounts', AccountResource::getUrl('index'), AccountResource::getUrl('create')] as $url) {
            $this->get($url)->assertOk();
        }

        // hidden without their page / permission: a role with the Chart of Accounts only
        $this->flushSession();
        $this->actingAs($this->lowUser('chartofaccounts.php', []));
        foreach ([QuickActions::CLASSIC, QuickActions::FILAMENT] as $ui) {
            $this->assertSame(['bankaccounts', 'chartofaccounts'], array_column(QuickActions::centers($ui)['banking']['extras'], 'key'), $ui);
        }
        $card = substr($html = (string) $this->get('/home')->assertOk()->getContent(), (int) strpos($html, 'ej-hc-banking'));
        $this->assertStringNotContainsString('data-target="#addaccountmodal"', $card);
        $this->assertStringNotContainsString(url('/viewaccounts'), $card);
        $html = (string) $this->get('/admin')->assertOk()->assertSee('Bank Center')->getContent();
        $card = substr($html, strpos($html, 'ej-hc-banking'));
        $this->assertStringNotContainsString('View Accounts', $card);
        $this->assertStringNotContainsString(AccountResource::getUrl('index').'"', $card);

        // each follows its own rule: Add Account by account.create (Classic modal), View Accounts by viewaccounts.php
        $this->flushSession();
        $this->actingAs($this->lowUser('viewaccounts.php', ['account.create']));
        $this->assertSame(['account', 'viewaccounts'], array_column(QuickActions::centers(QuickActions::CLASSIC)['banking']['extras'], 'key'));
        $this->assertContains('viewaccounts', array_column(QuickActions::centers(QuickActions::FILAMENT)['banking']['extras'], 'key'));
    }

    public function test_the_bank_center_links_view_transfers_view_cheques_and_view_journals(): void
    {
        $item = fn (string $ui, string $key) => array_column(QuickActions::centers($ui)['banking']['extras'] ?? [], null, 'key')[$key] ?? null;
        $classic = ['viewtransfers' => '/viewtransfersbt', 'viewcheques' => '/viewexpenses', 'viewjournals' => '/viewjournals'];
        $filament = ['viewtransfers' => BankTransferResource::getUrl('index'), 'viewcheques' => ExpenseResource::getUrl('index'), 'viewjournals' => JournalResource::getUrl('index')];

        // the super admin: the sidebar's three list pages in Classic, the three resource lists in the panel
        foreach ($classic as $key => $path) {
            $this->assertSame(url($path), $item(QuickActions::CLASSIC, $key)['url'], $key);
            $this->assertSame($filament[$key], $item(QuickActions::FILAMENT, $key)['url'], $key);
        }

        // drawn in the Bank Center of both home pages, and every target opens
        $html = (string) $this->get('/home')->assertOk()->getContent();
        $card = substr($html, strpos($html, 'ej-hc-banking'));
        $card = substr($card, 0, strpos($card, '</section>'));
        foreach (['View Transfers', 'View Cheques', 'View Journals', ...array_map(fn ($path) => 'href="'.url($path).'"', array_values($classic))] as $needle) {
            $this->assertStringContainsString($needle, $card);
        }
        $html = (string) $this->get('/admin')->assertOk()->getContent();
        $card = substr($html, strpos($html, 'ej-hc-banking'));
        $card = substr($card, 0, strpos($card, '</section>'));
        foreach (['View Transfers', 'View Cheques', 'View Journals', ...array_map(fn ($url) => 'href="'.$url.'"', array_values($filament))] as $needle) {
            $this->assertStringContainsString($needle, $card);
        }
        foreach ([...array_values($classic), ...array_values($filament)] as $url) {
            $this->get($url)->assertOk();
        }

        // each follows its own list page: a role with the cheque list only gets View Cheques
        $this->flushSession();
        $this->actingAs($this->lowUser('viewexpenses.php', []));
        foreach ([QuickActions::CLASSIC, QuickActions::FILAMENT] as $ui) {
            $this->assertSame(['viewcheques'], array_column(QuickActions::centers($ui)['banking']['extras'], 'key'), $ui);
        }
        $html = (string) $this->get('/home')->assertOk()->getContent();
        $card = substr($html, (int) strpos($html, 'ej-hc-banking'));
        $this->assertStringNotContainsString(url('/viewtransfersbt'), $card);
        $this->assertStringNotContainsString(url('/viewjournals'), $card);
    }

    public function test_the_customer_center_links_fixing_premium_and_the_transaction_lists(): void
    {
        $item = fn (string $ui, string $key) => array_column(QuickActions::centers($ui)['customers']['extras'] ?? [], null, 'key')[$key] ?? null;
        $classic = ['purchasefixing' => '/purchasefixing?branch=0', 'fixings' => '/viewfixings', 'purchasefixings' => '/viewpurchasefixings',
            'currencytransactions' => '/viewtransactionsc', 'metaltransactions' => '/viewtransactionsm'];
        $filament = ['purchasefixing' => PurchaseFixingResource::getUrl('create'), 'fixings' => FixMetalResource::getUrl('index'),
            'purchasefixings' => PurchaseFixingResource::getUrl('index'), 'currencytransactions' => TransactionCurrencyResource::getUrl('index'),
            'metaltransactions' => TransactionMetalResource::getUrl('index')];
        $labels = ['Add Fixing with Premium', 'View Fixing', 'View Fixing Premium', 'View Currency Transactions', 'View Metal Transactions'];

        // the super admin: the sidebar's pages in Classic, the panel's pages, with the Customer Center's labels
        foreach ($classic as $key => $path) {
            $this->assertSame(url($path), $item(QuickActions::CLASSIC, $key)['url'], $key);
            $this->assertSame($filament[$key], $item(QuickActions::FILAMENT, $key)['url'], $key);
        }
        $this->assertSame($labels, array_values(array_map(fn ($key) => $item(QuickActions::CLASSIC, $key)['label'], array_keys($classic))));

        // drawn in the Customer Center of both home pages, and every target opens
        foreach (['/home' => array_map(fn ($path) => url($path), $classic), '/admin' => $filament] as $home => $urls) {
            $html = (string) $this->get($home)->assertOk()->getContent();
            $card = substr($html, strpos($html, 'ej-hc-customers'));
            $card = substr($card, 0, strpos($card, '</section>'));
            foreach ([...$labels, ...array_map(fn ($url) => 'href="'.$url.'"', array_values($urls))] as $needle) {
                $this->assertStringContainsString($needle, $card, $home.' '.$needle);
            }
        }
        foreach ([...array_values($classic), ...array_values($filament)] as $url) {
            $this->get($url)->assertOk();
        }

        // each follows its own page: the Fixing & Premium list without its create page gets the list only
        $this->flushSession();
        $this->actingAs($this->lowUser('viewpurchasefixings.php,viewtransactionsc.php', []));
        foreach ([QuickActions::CLASSIC, QuickActions::FILAMENT] as $ui) {
            $this->assertSame(['purchasefixings', 'currencytransactions'], array_column(QuickActions::centers($ui)['customers']['extras'], 'key'), $ui);
        }
    }

    public function test_the_customer_center_hides_those_links_from_a_role_without_their_pages(): void
    {
        $item = fn (string $ui, string $key) => array_column(QuickActions::centers($ui)['customers']['extras'] ?? [], null, 'key')[$key] ?? null;

        // a role that may only create retail invoices and list the parties sees none of the four
        $this->actingAs($this->lowUser('createinvoice.php,viewparties.php', ['invoice.create']));
        foreach ([QuickActions::CLASSIC, QuickActions::FILAMENT] as $ui) {
            $this->assertSame(['customers'], array_column(QuickActions::centers($ui)['customers']['extras'], 'key'), $ui);
            foreach (['invoicewholesale', 'invoices', 'party', 'metaltransactions'] as $key) {
                $this->assertNull($item($ui, $key), $ui.' '.$key);
            }
        }
        $html = (string) $this->get('/home')->assertOk()->getContent();
        foreach (['/createinvoicewholesale', '/viewinvoices', '/viewtransactionsm', 'data-target="#addpartymodal"'] as $needle) {
            $this->assertStringNotContainsString($needle, substr($html, (int) strpos($html, 'ej-hc-customers')), $needle);
        }
        $this->get('/admin')->assertOk()->assertSee('Customer Center')->assertDontSee(['Wholesale Invoice', 'Metal Transactions', InvoiceResource::getUrl('create-wholesale')]);

        // each link follows its own page: wholesale entry without the invoice list opens in Classic only (the
        // panel's wholesale page belongs to the invoice resource, which needs viewinvoices.php), the metal list alone
        $this->flushSession();
        $this->actingAs($this->lowUser('createinvoicewholesale.php,viewtransactionsm.php', ['invoice.create']));
        $this->assertSame(['invoicewholesale', 'metaltransactions'], array_column(QuickActions::centers(QuickActions::CLASSIC)['customers']['extras'], 'key'));
        $this->assertSame(['metaltransactions'], array_column(QuickActions::centers(QuickActions::FILAMENT)['customers']['extras'], 'key'));
        $this->get('/createinvoicewholesale?branch=0')->assertOk();
        $this->get(InvoiceResource::getUrl('create-wholesale'))->assertForbidden();

        $this->flushSession();
        $this->actingAs($this->lowUser('createinvoicewholesale.php,viewinvoices.php', ['invoice.create']));
        foreach ([QuickActions::CLASSIC, QuickActions::FILAMENT] as $ui) {
            $this->assertSame(['invoicewholesale', 'invoices'], array_column(QuickActions::centers($ui)['customers']['extras'], 'key'), $ui);
        }
        $this->get(InvoiceResource::getUrl('create-wholesale'))->assertOk();
    }

    public function test_the_button_hides_when_nothing_is_allowed(): void
    {
        $this->actingAs($this->lowUser('viewinvoices.php', ['invoice.view']));

        $this->assertSame([], QuickActions::menu(QuickActions::CLASSIC));
        $this->assertSame([], QuickActions::menu(QuickActions::FILAMENT));
        $this->assertStringNotContainsString('ej-quicknew-btn', (string) $this->get('/home')->assertOk()->getContent());
    }

    // ------------------------------------------------------------------ Cash & bank

    public function test_bank_balances_equal_the_chart_of_accounts_and_the_balance_sheet(): void
    {
        $usd = (int) (DB::table('tbl_currency')->where('id', '!=', 1)->value('id') ?? 0);
        $mine = $this->row('tbl_account', ['name' => 'Home Test Bank', 'type' => 1, 'currency' => 1, 'branch' => $this->branch, 'currency_opening_balance' => 1234.5]);
        $other = $this->row('tbl_account', ['name' => 'Home Test Other Bank', 'type' => 1, 'currency' => $usd ?: 1, 'branch' => $this->otherBranch, 'currency_opening_balance' => 100]);

        $all = (new HomeDashboard)->cashAndBank(0);
        $byId = array_column($all['accounts'], null, 'id');
        $this->assertArrayHasKey($mine, $byId);
        $this->assertArrayHasKey($other, $byId);

        // every account = its Chart of Accounts line (Bank section)
        $chart = array_column(array_filter((new ChartOfAccounts)->rows(null, null, false, 1), fn ($r) => isset($r['_id'])), null, '_id');
        foreach ($all['accounts'] as $account) {
            $this->assertSame(
                trim(strip_tags((string) $chart[$account['id']]['balance'])),
                HomeDashboard::amount($account['balance']).' '.$account['currency'],
                $account['name'],
            );
        }

        // the total = the Balance Sheet's "Bank Balance" (every branch, today)
        $sheet = collect((new BalanceSheet)->build(null, $this->today))->first(fn ($r) => strip_tags((string) $r['type']) === 'Bank Balance');
        $this->assertSame(trim(strip_tags((string) $sheet['currency'])), HomeDashboard::amount($all['total']).' '.$all['base']);

        // one branch: only its accounts
        $one = (new HomeDashboard)->cashAndBank($this->branch);
        $this->assertSame([$mine], array_column($one['accounts'], 'id'));
        $this->assertEqualsWithDelta(1234.5, $one['total'], 0.001);
    }

    // ------------------------------------------------------------------ Gold rate & stock

    public function test_stock_grams_equal_the_branch_stock_page(): void
    {
        $karat = MetalRates::PRIMARY_KARAT;
        $item = $this->row('tbl_item', ['karat' => $karat, 'item_code' => 'HOMEBC', 'description' => 'Home barcode item', 'barcodeable' => 1, 'standard_purity' => 0.916]);
        $this->row('tbl_item_barcode', ['item_id' => $item, 'branch' => $this->branch, 'available' => 0, 'gweight' => 10, 'pweight' => 9.16, 'barcode' => 'HOME1']);
        $this->row('tbl_item_barcode', ['item_id' => $item, 'branch' => $this->branch, 'available' => 0, 'gweight' => 5.5, 'pweight' => 5.038, 'barcode' => 'HOME2']);
        $this->row('tbl_item_barcode', ['item_id' => $item, 'branch' => $this->branch, 'available' => 1, 'gweight' => 99, 'pweight' => 90, 'barcode' => 'HOME3']); // sold

        $stock = (new HomeDashboard)->goldAndStock($this->branch);
        $page = BranchStock::build($this->branch, false);

        $this->assertEqualsWithDelta(15.5, $stock['barcode']['gweight'], 0.0001);
        $this->assertEqualsWithDelta(14.198, $stock['barcode']['pweight'], 0.0001);
        $this->assertEqualsWithDelta(2, $stock['barcode']['quantity'], 0.0001);
        $this->assertEqualsWithDelta(15.5 * MetalRates::for($karat), $stock['barcode']['value'], 0.001);
        $this->assertEqualsWithDelta($page['totals']['gweight'], $stock['total']['gweight'], 0.0001);
        $this->assertEqualsWithDelta($page['totals']['pweight'], $stock['total']['pweight'], 0.0001);

        // all branches = the stock page of every branch added up
        $all = (new HomeDashboard)->goldAndStock(0);
        $sum = 0.0;
        foreach (array_keys(HomeDashboard::branchOptions()) as $id) {
            // the card's grams are Gold's (another metal has a row of its own, never added to Gold)
            $sum += BranchStock::build((int) $id, false, Metal::GOLD)['totals']['gweight'];
        }
        $this->assertEqualsWithDelta($sum, $all['total']['gweight'], 0.0001);
        $this->assertEqualsWithDelta($all['barcode']['gweight'] + $all['nonbarcode']['gweight'], $all['total']['gweight'], 0.0001);
    }

    // ------------------------------------------------------------------ Today's activity

    public function test_todays_counts_and_totals_are_what_the_documents_say(): void
    {
        $doc = fn (array $v) => $v + ['party' => $this->party, 'branch' => $this->branch, 'currency' => 1, 'date' => $this->today, 'creator' => $this->admin->userid, 'created_at' => now()];

        $first = $this->row('tbl_invoice', $doc(['total' => 100, 'exchangerate' => 1]));
        $second = $this->row('tbl_invoice', $doc(['total' => 50, 'exchangerate' => 2, 'created_at' => now()->addMinute()]));
        $this->row('tbl_invoice', $doc(['total' => 999, 'exchangerate' => 1, 'date' => '2020-01-01'])); // not today
        $this->row('tbl_invoice', $doc(['total' => 777, 'exchangerate' => 1, 'branch' => $this->otherBranch])); // other branch
        $this->row('tbl_transaction_currency', $doc(['type' => 2, 'amount' => 40, 'schemedetailsidpaid' => 0]));
        $this->row('tbl_bill', $doc(['total' => 300, 'exchangerate' => 1]));

        $activity = (new HomeDashboard)->todaysActivity($this->branch);
        $this->assertSame(2, $activity['types']['sales']['count']);
        $this->assertEqualsWithDelta(200.0, $activity['types']['sales']['total'], 0.001);
        $this->assertSame(1, $activity['types']['receipts']['count']);
        $this->assertEqualsWithDelta(40 * (float) fetchcurrencyexchangerate(1), $activity['types']['receipts']['total'], 0.001);
        $this->assertSame(1, $activity['types']['purchases']['count']);
        $this->assertSame(0, $activity['types']['payments']['count']);

        // the Daily Report lists the same documents (its last row is the total)
        $this->assertCount(2, array_filter(Sales::rows([$this->today, $this->today], $this->branch), fn ($r) => empty($r['_total'])));
        $this->assertCount(1, array_filter(Received::rows([$this->today, $this->today], $this->branch), fn ($r) => empty($r['_total'])));

        // latest first, each linking to its view page
        $this->assertCount(4, $activity['latest']);
        $this->assertSame([$second, 'Invoice'], [$activity['latest'][0]['number'], $activity['latest'][0]['type']]);
        $this->assertStringEndsWith('/viewinvoice?id='.$second, $activity['latest'][0]['url']);
        $this->assertSame('Home Test Party 0501112223', $activity['latest'][0]['party']);
        $this->assertStringEndsWith('/admin/invoices/'.$first, collect((new HomeDashboard(QuickActions::FILAMENT))->todaysActivity($this->branch)['latest'])->firstWhere('number', $first)['url']);
    }

    // ------------------------------------------------------------------ branch rule

    public function test_a_branch_user_only_sees_their_own_branch(): void
    {
        $this->row('tbl_account', ['name' => 'Home Test Bank', 'type' => 1, 'currency' => 1, 'branch' => $this->branch, 'currency_opening_balance' => 10]);
        $this->row('tbl_account', ['name' => 'Home Test Other Bank', 'type' => 1, 'currency' => 1, 'branch' => $this->otherBranch, 'currency_opening_balance' => 20]);
        $this->row('tbl_invoice', ['party' => $this->party, 'branch' => $this->otherBranch, 'currency' => 1, 'exchangerate' => 1, 'date' => $this->today, 'total' => 5, 'created_at' => now()]);

        $this->actingAs($this->user('home.branchuser', 1, $this->branch));

        $this->assertFalse(HomeDashboard::canPickBranch());
        $this->assertSame($this->branch, HomeDashboard::branch($this->otherBranch));
        $this->assertSame($this->branch, HomeDashboard::branch(0));
        $this->assertSame(['Home Test Bank'], array_column((new HomeDashboard)->cashAndBank(HomeDashboard::branch($this->otherBranch))['accounts'], 'name'));
        $this->assertSame(0, (new HomeDashboard)->todaysActivity(HomeDashboard::branch($this->otherBranch))['types']['sales']['count']);

        // the AJAX endpoint ignores a forged ?branch=
        $html = (string) $this->get('/insights/widget/cash?branch='.$this->otherBranch)->assertOk()->getContent();
        $this->assertStringContainsString('Home Test Bank', $html);
        $this->assertStringNotContainsString('Home Test Other Bank', $html);

        // an admin of every branch picks; an unknown branch falls back to all
        $this->actingAs($this->admin);
        $this->assertTrue(HomeDashboard::canPickBranch());
        $this->assertSame($this->otherBranch, HomeDashboard::branch($this->otherBranch));
        $this->assertSame(0, HomeDashboard::branch(999999));
    }

    // ------------------------------------------------------------------ pages

    public function test_both_home_pages_and_insights_render_for_the_super_admin(): void
    {
        $this->assertSame(url('/home'), Legacy::homeRedirect()->getTargetUrl());

        // Home: the three centers, workflow arrows, the Insights tab; no widgets
        $html = (string) $this->get('/home')->assertOk()->getContent();
        foreach (['Vendor Center', 'Customer Center', 'Bank Center', 'Enter Bill', 'Pay Supplier', 'Create Invoice', 'Receive Payment',
            'Expense / Cheque', 'Daily Report', 'ej-hc-arrow', 'ej-quicknew-btn', url('/insights')] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringNotContainsString('data-home-widget', $html);
        $this->assertLessThan(strpos($html, 'ej-hc-customers'), strpos($html, 'ej-hc-vendors'));
        $this->assertLessThan(strpos($html, 'ej-hc-banking'), strpos($html, 'ej-hc-customers'));
        // then the Metal, Inventory and Company Centers
        foreach (['Metal Center', 'Inventory Center', 'Company Center', 'Metal Opening', 'Transfer Metal', 'Branch Stock', 'Profit &amp; Loss', 'VAT Return',
            'data-target="#transfermetlamodal"', 'data-target="#addremindermodal"', url('/generalset')] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertLessThan(strpos($html, 'ej-hc-metal'), strpos($html, 'ej-hc-banking'));
        $this->assertLessThan(strpos($html, 'ej-hc-inventory'), strpos($html, 'ej-hc-metal'));
        $this->assertLessThan(strpos($html, 'ej-hc-company'), strpos($html, 'ej-hc-inventory'));
        $this->assertSame(2, substr_count($html, 'ej-hc-arrow"')); // only the Vendor and Customer workflows
        // the Inventory Center's two stock reports, after Stock Aging
        $inventory = substr($html, strpos($html, 'ej-hc-inventory'), strpos($html, 'ej-hc-company') - strpos($html, 'ej-hc-inventory'));
        foreach (['Stock by Purity', 'Making Cost', 'fas fa-layer-group', 'fas fa-hammer', url('/nonbarcodestockbypurity'), url('/makingcostreport')] as $needle) {
            $this->assertStringContainsString($needle, $inventory);
        }
        $this->assertLessThan(strpos($inventory, 'Stock by Purity'), strpos($inventory, 'Stock Aging'));
        $this->assertLessThan(strpos($inventory, 'Making Cost'), strpos($inventory, 'Stock by Purity'));

        // Insights: the four widgets and the branch picker
        $html = (string) $this->get('/insights')->assertOk()->getContent();
        foreach (['data-home-widget="cash"', 'data-home-widget="stock"', 'data-home-widget="activity"', 'data-home-widget="alerts"', 'All branches', url('/home')] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        foreach (array_keys(HomeDashboard::WIDGETS) as $widget) {
            $this->get('/insights/widget/'.$widget)->assertOk();
        }
        $this->get('/insights/widget/nope')->assertForbidden();

        $this->get('/admin')->assertOk()->assertSee(['Vendor Center', 'Customer Center', 'Bank Center', 'Create Invoice', Insights::getUrl(),
            'Metal Center', 'Inventory Center', 'Company Center', 'Fixing Report', 'Stock Ledger', 'Trial Balance', TransferMetal::getUrl(), GeneralSettings::getUrl(),
            'Stock by Purity', 'Making Cost', NonBarcodeStockByPurity::getUrl(), MakingCost::getUrl()]);
        $this->get(Insights::getUrl())->assertOk()->assertSee(['Insights', 'Branch']);
        foreach ([CashBank::class => 'Total in', GoldStock::class => 'Stock value', TodayActivity::class => 'Latest documents', AlertsReminders::class => 'Alerts'] as $widget => $text) {
            Livewire::test($widget, ['pageFilters' => ['branch' => 0]])->assertOk()->assertSee($text);
        }
        Livewire::test(Home::class)->assertOk()->assertSee('Bank Center');
        Livewire::test(Insights::class)->assertOk();
    }

    public function test_both_home_pages_render_for_a_low_permission_role(): void
    {
        $this->actingAs($this->lowUser('createinvoice.php,viewinvoices.php', ['invoice.view', 'invoice.create']));

        $html = (string) $this->get('/home')->assertOk()->getContent();
        $this->assertStringContainsString('Customer Center', $html);
        $this->assertStringContainsString('Create Invoice', $html);
        $this->assertStringNotContainsString('Vendor Center', $html);
        $this->assertStringNotContainsString('Bank Center', $html);
        $this->assertStringNotContainsString('entertransactionc?branch=0&amp;type=2', $html);
        $this->assertStringNotContainsString(url('/insights'), $html); // no widget, no Insights tab
        $this->get('/insights')->assertForbidden();

        $this->get('/admin')->assertOk()->assertSee(['Customer Center', 'Create Invoice'])->assertDontSee(['Vendor Center', 'Bank Center']);
        $this->assertFalse(Insights::canAccess());
    }

    public function test_insights_shows_only_the_widgets_of_the_role(): void
    {
        $this->actingAs($this->lowUser('createinvoice.php,viewinvoices.php,dailyreport.php', ['invoice.view', 'invoice.create', 'page.dailyreport']));

        $this->assertSame(['activity' => "Today's activity"], HomeDashboard::visibleWidgets());

        $html = (string) $this->get('/insights')->assertOk()->getContent();
        $this->assertStringContainsString('data-home-widget="activity"', $html);
        $this->assertStringNotContainsString('data-home-widget="cash"', $html);
        $this->get('/insights/widget/activity')->assertOk();
        $this->get('/insights/widget/cash')->assertForbidden();
        $this->get('/insights/widget/stock')->assertForbidden();

        // the Daily Report puts the Bank Center on the home page, with that icon only
        $this->assertSame(['dailyreport'], array_column(QuickActions::centers(QuickActions::CLASSIC)['banking']['extras'], 'key'));

        $this->assertFalse(CashBank::canView());
        $this->assertTrue(TodayActivity::canView());
        $this->get(Insights::getUrl())->assertOk();
    }
}
