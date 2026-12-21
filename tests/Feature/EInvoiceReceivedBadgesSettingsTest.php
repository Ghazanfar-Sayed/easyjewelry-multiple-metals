<?php

namespace Tests\Feature;

use App\Filament\Pages\GeneralSettings;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Models\PartyType;
use App\Models\Role;
use App\Models\User;
use App\Services\EInvoice\Connection;
use App\Services\EInvoice\Inbound\InboundMatcher;
use App\Services\EInvoice\Inbound\InboundSync;
use App\Services\EInvoice\Provider\ProviderFactory;
use App\Services\EInvoice\Provider\SampleProvider;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\EInvoiceReceivedUi;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use App\Support\PostedDocument;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * E-invoicing W3, received supplier e-invoices on OUR side: the "Supplier e-invoice … received ✓" / "Waiting for
 * the supplier's e-invoice" badge of the bill view pages (Classic + Filament), the register's "Sent as" cell, the
 * taxpayer / grant id and "Test connection" of General Settings › Tax › E-invoicing (both UIs) and the
 * einvoice_inbound permission in both role editors.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/EInvoiceReceivedBadgesSettingsTest.php
 */
class EInvoiceReceivedBadgesSettingsTest extends TestCase
{
    use InsertsLegacyRows;

    private const SHOP_TRN = '100123456700003';

    private User $admin;

    private int $home;

    private int $item;

    /** Al Noor Gold Refinery LLC, TRN 100987654300003 (seller of tests/Fixtures/einvoice/ubl/invoice.xml). */
    private int $alNoor;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update([
            'closing_date' => null, 'closing_password' => null, 'vat_rate' => 5, 'amount_accuracy' => 2, 'trn' => self::SHOP_TRN,
            'einvoice_start_date' => '2026-10-01', 'einvoice_taxpayer_id' => '', 'einvoice_grant_id' => '',
            'einvoice_inbound_cursor' => null, 'einvoice_inbound_last_sync' => null,
        ]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        DB::table('tbl_einvoice_inbound')->delete();
        config(['einvoice.provider' => 'sample']);
        Storage::fake('local');
        ProviderFactory::swap(null);
        $this->refreshCaches();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->admin = User::where('role', Role::ADMIN)->firstOrFail();
        $this->actingAs($this->admin);
        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'EIRB-BAR', 'description' => 'EIRB bar', 'standard_purity' => 0.999, 'actual_purity' => 0.999, 'barcodeable' => 2, 'taxable' => 1]);
        $this->alNoor = $this->row('tbl_party', ['party_name' => 'Al Noor Gold Refinery LLC', 'type' => PartyType::BUSINESS, 'contact_number' => 'EIRB-'.uniqid(), 'currency' => 1,
            'branch' => $this->home, 'trn' => '100987654300003', 'country' => 'AE', 'vat_registered' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        ProviderFactory::swap(null);
        $this->refreshCaches();

        parent::tearDown();
    }

    private function refreshCaches(): void
    {
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
        ClosingDate::instance()->refreshFiled();
        PostedDocument::forget();
        LegacyAccess::flush();
    }

    /** A VAT bill (Unfix: VAT = totalmaking − subtotalmaking) with one SR line. */
    private function bill(float $net, float $vat, string $date, string $ref = ''): int
    {
        $id = $this->row('tbl_bill', ['billtype' => 1, 'billtax' => 1, 'date' => $date, 'party' => $this->alNoor, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 10, 'subtotal' => $net, 'vat' => $vat, 'total' => $net + $vat, 'subtotalmaking' => $net, 'totalmaking' => $net + $vat,
            'roundoff' => 0, 'branch' => $this->home, 'billrefnumber' => $ref, 'creator' => $this->admin->userid]);
        $this->row('tbl_bill_details', ['bill_id' => $id, 'item_id' => $this->item, 'description' => 'Grams bought', 'quantity' => 1, 'gweight' => 10, 'pweight' => 10,
            'subtotal' => $net, 'vat' => $vat, 'total' => $net + $vat, 'totalmaking' => $net, 'branch' => $this->home, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    /** The invoice fixture uploaded and matched to a new bill (AN-INV-2026-0142, 9700 + 485). @return array{0: int, 1: int} [inbound id, bill id] */
    private function matchedBill(): array
    {
        $inbound = (new InboundSync(new SampleProvider))->importXml((string) file_get_contents(base_path('tests/Fixtures/einvoice/ubl/invoice.xml')), (int) $this->admin->userid, 'invoice.xml')['id'];
        $bill = $this->bill(9700, 485, '2026-11-18', 'AN-INV-2026-0142');
        $this->assertTrue(InboundMatcher::match($inbound, 'bill', $bill, (int) $this->admin->userid)['ok']);
        PostedDocument::forget();

        return [$inbound, $bill];
    }

    // ---- our documents --------------------------------------------------------------------------

    public function test_a_matched_bill_shows_the_received_badge_in_both_uis(): void
    {
        [$inbound, $bill] = $this->matchedBill();
        $label = 'Supplier e-invoice AN-INV-2026-0142 received ✓ (matched '.date('d-m-Y').')';

        $state = EInvoiceReceivedUi::receivedState('bill', PostedDocument::row('bill', $bill));
        $this->assertSame(['received', $label], [$state['state'], $state['label']]);
        $this->assertSame(EInvoiceReceivedUi::rowUrl($inbound), $state['url']);

        foreach (['/viewbillwholesale', '/viewbill'] as $page) {
            $this->get($page.'?id='.$bill)->assertOk()
                ->assertSee('ej-einvoice-received', false)->assertSee($label)
                ->assertSee(e(EInvoiceReceivedUi::rowUrl($inbound)), false)
                ->assertDontSee('ej-einvoice-waiting', false);
        }
        $this->get('/admin/bills/'.$bill)->assertOk()
            ->assertSee('ej-einvoice-received', false)->assertSee($label)
            ->assertSee(e(EInvoiceReceivedUi::rowUrl($inbound, true)), false);
    }

    public function test_an_unmatched_vat_bill_after_the_start_date_is_waiting(): void
    {
        $waiting = $this->bill(500, 25, '2026-11-10');
        $before = $this->bill(500, 25, '2026-09-10'); // before the start date: not in the register
        $noVat = $this->bill(500, 0, '2026-11-10');
        DB::table('tbl_bill')->where('id', $noVat)->update(['billtax' => 0]);
        DB::table('tbl_bill_details')->where('bill_id', $noVat)->update(['vat_code' => 'OP', 'vat_rate' => 0]);
        PostedDocument::forget();

        $this->get('/viewbillwholesale?id='.$waiting)->assertOk()
            ->assertSee('ej-einvoice-waiting', false)->assertSee('Waiting for the supplier&#039;s e-invoice', false)
            ->assertDontSee('ej-einvoice-received', false);
        $this->get('/viewbillwholesale?id='.$before)->assertOk()->assertDontSee('ej-einvoice-waiting', false);
        $this->get('/admin/bills/'.$waiting)->assertOk()->assertSee('ej-einvoice-waiting', false)->assertSee('Waiting for the supplier');
        $this->assertNull(EInvoiceReceivedUi::receivedState('bill', PostedDocument::row('bill', $before)));

        // a supplier under a self-billing agreement: we issue it, nothing to wait for
        DB::table('tbl_party')->where('id', $this->alNoor)->update(['self_billing_ref' => 'SBA-9', 'self_billing_from' => '2026-10-01']);
        PostedDocument::forget();
        $this->assertNull(EInvoiceReceivedUi::receivedState('bill', PostedDocument::row('bill', $waiting)));
    }

    public function test_the_register_cell_says_received_or_waiting_in_both_uis(): void
    {
        [, $bill] = $this->matchedBill();
        $waiting = $this->bill(500, 25, '2026-11-10');

        $this->assertSame('✓ received', EInvoiceReceivedUi::registerCell('bill', $bill));
        $this->assertSame('waiting', EInvoiceReceivedUi::registerCell('bill', $waiting));
        $this->assertNull(EInvoiceReceivedUi::registerCell('invoice', $bill));

        $this->get('/einvoicing?status=all&type=bill')->assertOk()
            ->assertSee('ej-einvoice-received', false)->assertSee('✓ received')
            ->assertSee('ej-einvoice-waiting', false);
        $this->get('/admin/reports/e-invoicing?status=all&type=bill')->assertOk()
            ->assertSee('ej-einvoice-received', false)->assertSee('✓ received')
            ->assertSee('ej-einvoice-waiting', false);
    }

    // ---- settings -------------------------------------------------------------------------------

    private function classicForm(array $overrides = []): array
    {
        return $overrides + [
            'save' => 'save', 'company_name' => (string) cfg('company_name') ?: 'EIRB Jewellers', 'website' => '', 'trn' => self::SHOP_TRN, 'emirate' => 'DXB',
            'cookie_lifetime' => 24, 'exchange_rate_accuracy' => 4, 'weight_accuracy' => 3, 'amount_accuracy' => 2, 'print_language' => 'en', 'country' => 'AE',
        ];
    }

    public function test_the_classic_settings_save_the_taxpayer_and_grant_id_and_test_the_connection(): void
    {
        $this->get('/generalset')->assertOk()
            ->assertSee('name="einvoice_taxpayer_id"', false)->assertSee('name="einvoice_grant_id"', false)
            ->assertSee('E-invoicing ASP')->assertSee('Sample — test data')->assertSee('id="gs-einvoice-test"', false)
            ->assertDontSee('api_key', false);

        $this->post('/generalset', $this->classicForm(['einvoice_taxpayer_id' => '  txpay_0123456789abcdef  ', 'einvoice_grant_id' => 'tgr_abc']))->assertRedirect();
        $this->assertSame(['txpay_0123456789abcdef', 'tgr_abc'], [Connection::taxpayerId(), Connection::grantId()]);

        // a form without the fields keeps them; a bad value is refused on the Tax tab
        $this->post('/generalset', $this->classicForm())->assertRedirect();
        $this->assertSame('txpay_0123456789abcdef', Connection::taxpayerId());
        $this->post('/generalset', $this->classicForm(['einvoice_taxpayer_id' => 'has spaces in it']))->assertRedirect('/generalset#tax')->assertSessionHas('generalset_error', 'einvoice_taxpayer_id');
        $this->assertSame('txpay_0123456789abcdef', Connection::taxpayerId());
        $this->post('/generalset', $this->classicForm(['einvoice_grant_id' => '']))->assertRedirect();
        $this->assertNull(Connection::grantId());

        $this->post('/generalset/einvoicetest')->assertRedirect('/generalset#tax')
            ->assertSessionHas('swal', fn ($swal) => $swal['icon'] === 'success' && $swal['title'] === 'Connected to Sample data' && str_contains($swal['text'], self::SHOP_TRN));
    }

    public function test_the_filament_settings_save_the_taxpayer_and_grant_id_and_test_the_connection(): void
    {
        $page = Livewire::test(GeneralSettings::class)
            ->assertSee('Taxpayer ID at the ASP')->assertSee('E-invoicing ASP (FTA-accredited service provider) — Sample — test data');
        $page->fillForm(['einvoice_taxpayer_id' => 'txpay_panel01', 'einvoice_grant_id' => 'tgr_panel'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(['txpay_panel01', 'tgr_panel'], [Connection::taxpayerId(), Connection::grantId()]);

        Livewire::test(GeneralSettings::class)->fillForm(['einvoice_taxpayer_id' => 'bad value'])->call('save')
            ->assertHasFormErrors(['einvoice_taxpayer_id']);
        $this->assertSame('txpay_panel01', Connection::taxpayerId());

        Livewire::test(GeneralSettings::class)
            ->callAction(TestAction::make('einvoiceTestConnection')->schemaComponent('settings-tabs.tax.einvoice-connection-actions', 'form'))
            ->assertNotified('Connected to Sample data');
    }

    // ---- the permission -------------------------------------------------------------------------

    public function test_the_inbound_permission_is_in_both_role_editors(): void
    {
        $role = Role::create(['name' => 'EIRB role', 'allowedurls' => 'vatreport.php']);

        $this->get('/editrole?id='.$role->id)->assertOk()
            ->assertSee('value="'.Permissions::EINVOICE_INBOUND.'"', false)->assertSee('Manage received e-invoices');
        Livewire::test(EditRole::class, ['record' => $role->id])->assertSee('Manage received e-invoices');
    }
}
