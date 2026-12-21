<?php

namespace Tests\Feature;

use App\Filament\Pages\GeneralSettings;
use App\Filament\Pages\Reports\EInvoicing;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Parties\Pages\CreateParty;
use App\Filament\Resources\Parties\Pages\EditParty;
use App\Filament\Resources\Parties\Pages\ListParties;
use App\Filament\Resources\SalesReturns\Pages\CreateSalesReturn;
use App\Models\Party;
use App\Models\PartyType;
use App\Models\Role;
use App\Models\User;
use App\Services\EInvoice\Provider\WafeqProvider;
use App\Services\EInvoice\Readiness;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\EInvoiceSettings;
use App\Support\LegacyAccess;
use App\Support\PartyEInvoice;
use App\Support\PostedDocument;
use App\Support\ReturnNote;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * E-invoicing W0 "data readiness" (provider-neutral, PINT-AE terms): the party's buyer data and Peppol ID,
 * the "Business parties missing e-invoice data" filter, Settings › Tax › E-invoicing, the invoice due date,
 * the credit note reason code, App\Services\EInvoice\Readiness (what is sent, what is missing) and where the
 * screens of both UIs show it.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/EInvoiceReadinessTest.php
 */
class EInvoiceReadinessTest extends TestCase
{
    use InsertsLegacyRows;

    private const TRN = '100200300400503';

    /** A valid UAE IBAN (ISO 13616 check digits). */
    private const IBAN = 'AE070331234567890123456';

    private User $admin;

    private int $home;

    private int $item;

    private int $salesman;

    private int $business;

    private int $walkIn;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->today = date('Y-m-d');
        DB::table('tbl_config')->where('id', 1)->update([
            'closing_date' => null, 'vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3,
            'einvoice_start_date' => date('Y-m-d', strtotime('-60 days')),
            'einvoice_iban' => self::IBAN, 'einvoice_payment_means' => '30', 'einvoice_payment_terms' => 0,
            'einvoice_unit_gram' => 'GRM', 'einvoice_unit_piece' => 'H87', 'einvoice_unit_carat' => 'CTM', 'einvoice_send_b2c' => 0,
        ]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        config(['einvoice.provider' => 'wafeq']);
        $this->refreshCaches();

        $this->admin = User::where('role', Role::ADMIN)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'EIR-CHAIN', 'description' => 'EIR chain', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 2, 'taxable' => 1]);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'EIR Salesman', 'branch' => $this->home, 'active' => 1]);
        $this->business = $this->party('EIR Ready Trading LLC', self::TRN, $this->readyData());
        $this->walkIn = $this->party('EIR Walk-in', '');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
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

    /** @return array<string, string> the buyer data of an e-invoice-ready party */
    private function readyData(): array
    {
        return ['address' => 'Warehouse 7, Al Quoz 3', 'city' => 'Dubai', 'country' => 'AE', 'emirate' => 'DXB',
            'legal_reg_type' => 'TL', 'legal_reg_id' => 'CN-7654321', 'legal_reg_authority' => 'Dubai Economy and Tourism'];
    }

    private function party(string $name, string $trn, array $extra = []): int
    {
        return $this->row('tbl_party', $extra + ['party_name' => $name, 'type' => 1, 'contact_number' => 'EIR-'.uniqid(), 'currency' => 1,
            'branch' => $this->home, 'trn' => $trn, 'country' => 'AE', 'vat_registered' => $trn !== '' ? 1 : 0]);
    }

    /** An invoice row with one line of each tax code given. */
    private function invoice(int $party, array $codes = ['SR'], array $extra = []): int
    {
        $id = $this->row('tbl_invoice', $extra + ['invoicetype' => 2, 'invoicetax' => 1, 'date' => $this->today, 'party' => $party,
            'currency' => 1, 'exchangerate' => 1, 'totalquantity' => 1, 'totalgweight' => 10, 'totalpweight' => 10, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050,
            'subtotalmaking' => 100, 'totalmaking' => 100, 'roundoff' => 0, 'branch' => $this->home, 'invoicerefnumber' => 'EIR', 'memo' => '']);
        foreach ($codes as $code) {
            $this->row('tbl_invoice_details', ['invoice_id' => $id, 'item_id' => $this->item, 'item_details_id' => 0, 'description' => 'EIR chain', 'quantity' => 1,
                'gweight' => 10, 'pweight' => 10, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'totalmaking' => 100, 'branch' => $this->home, 'vat_code' => $code, 'vat_rate' => 5]);
        }

        return $id;
    }

    private function salesReturn(int $party, array $extra = []): int
    {
        $id = $this->row('tbl_sales_return', $extra + ['salesreturntype' => 2, 'salesreturntax' => 1, 'date' => $this->today, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 4, 'subtotal' => 200, 'vat' => 10, 'total' => 210, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => $this->home]);
        $this->row('tbl_sales_return_details', ['salesreturn_id' => $id, 'item_id' => $this->item, 'description' => 'Grams back', 'quantity' => 1, 'gweight' => 4, 'pweight' => 4,
            'subtotal' => 200, 'vat' => 10, 'total' => 210, 'branch' => $this->home, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    private function invoiceForm(int $party, array $extra = []): array
    {
        return $extra + [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'date' => '10/05/2032', 'party' => $party, 'currency' => 1,
            'exchangeratecreateinvoice' => 1, 'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 0,
            'invoicetype' => 1, 'invoicehedgetype' => 2, 'invoicetax' => 1, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'item_id' => [$this->item], 'productdetailsid' => [0], 'productbarcodeable' => [2], 'productdesc' => ['EIR chain'],
            'productpurity' => [0.916], 'productqty' => [1], 'productgweight' => [10], 'productpweight' => [9.16],
            'productunitmaking' => [100], 'producttotalmaking' => [1000], 'productsubtotal' => [1000], 'productvat' => [50], 'producttotal' => [1050],
            'subtotalamountshow' => 1000, 'vatamountshow' => 50, 'totalamountshow' => 1050, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 10, 'totalpweightshow' => 9.16,
        ];
    }

    private function returnForm(int $party, array $extra = []): array
    {
        return $extra + [
            'saveentersalesreturn' => 1, 'entersalesreturnbranch' => $this->home, 'party' => $party, 'date' => date('d/m/Y'),
            'salesreturntax' => 2, 'salesreturntype' => 2, 'salesreturnrefnumber' => 'EIR-SR', 'currency' => 1, 'exchangerateentersalesreturn' => 1,
            'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 3.6725, 'roundingamount' => 0,
            'item_id' => [$this->item], 'productdesc' => ['EIR returned'], 'productpurity' => [0.916], 'productqty' => [1],
            'productgweight' => [10], 'productpweight' => [9.16], 'productunitmaking' => [10], 'producttotalmaking' => [100],
            'productsubtotal' => [100], 'productvat' => [0], 'producttotal' => [100], 'productbarcodeable' => [2],
            'subtotalamountshow' => 100, 'vatamountshow' => 0, 'totalamountshow' => 100, 'totalquantityshow' => 1, 'totalgweightshow' => 10, 'totalpweightshow' => 9.16,
        ];
    }

    private function newest(string $table, int $party): ?object
    {
        return DB::table($table)->where('party', $party)->orderByDesc('id')->first();
    }

    // ---------------------------------------------------------------- the party

    public function test_the_buyer_data_rules_and_the_peppol_id(): void
    {
        $this->assertSame('0235:1002003004', PartyEInvoice::peppolId(self::TRN));
        $this->assertNull(PartyEInvoice::peppolId('10020030040050'));
        $this->assertNull(PartyEInvoice::peppolId(''));
        $this->assertNotNull(PartyEInvoice::trnWarning('12345'));
        $this->assertNull(PartyEInvoice::trnWarning(self::TRN));

        // the form rules: a known type, a number needs its type; the authority only for TL, the country only for PAS
        $this->assertSame('legal_reg_type', PartyEInvoice::fromInput(['legal_reg_type' => 'CL', 'legal_reg_id' => '1'])[1]['field']);
        $this->assertSame('legal_reg_type', PartyEInvoice::fromInput(['legal_reg_id' => '784-1990-1234567-1'])[1]['field']);
        $this->assertSame('legal_reg_country', PartyEInvoice::fromInput(['legal_reg_type' => 'PAS', 'legal_reg_id' => 'P1', 'legal_reg_country' => 'ZZ'])[1]['field']);
        [$values] = PartyEInvoice::fromInput(['legal_reg_type' => 'eid', 'legal_reg_id' => '784', 'legal_reg_authority' => 'x', 'legal_reg_country' => 'IN', 'city' => ' Sharjah ']);
        $this->assertSame(['Sharjah', 'EID', '784', '', ''], array_values($values));
        // a key the form did not send keeps the stored value
        $this->assertSame('Ajman', PartyEInvoice::fromInput([], (object) ['city' => 'Ajman'])[0]['city']);

        // what a business party lacks; a walk-in (no TRN) lacks nothing
        $ready = (object) (['trn' => self::TRN] + $this->readyData());
        $this->assertSame([], PartyEInvoice::missing($ready));
        $this->assertTrue(PartyEInvoice::ready($ready));
        $this->assertSame([], PartyEInvoice::missing(['trn' => '']));
        $this->assertNull(PartyEInvoice::badge(['trn' => '']));
        $missing = PartyEInvoice::missing(['trn' => '123', 'country' => 'AE']);
        foreach (['a 15-digit TRN', 'the address (street)', 'the city', 'the emirate', 'the legal registration (type and number)'] as $label) {
            $this->assertContains($label, $missing);
        }
        $this->assertSame(['the authority that issued the trade licence'], PartyEInvoice::missing(['legal_reg_authority' => ''] + (array) $ready));
        $this->assertSame(['the country that issued the passport'], PartyEInvoice::missing(['legal_reg_type' => 'PAS'] + (array) $ready));
        // abroad: no emirate needed
        $this->assertSame([], PartyEInvoice::missing(['country' => 'SA', 'emirate' => ''] + (array) $ready));
    }

    public function test_the_classic_modals_save_the_buyer_data_and_the_list_shows_and_filters_it(): void
    {
        $contact = '+97150'.random_int(1000000, 9999999);
        $add = [
            'partynameaddparty' => 'EIR Classic Dealer', 'typeaddparty' => PartyType::BUSINESS, 'descriptionaddparty' => '',
            'contact_numberaddparty' => $contact, 'emailaddparty' => '', 'trnaddparty' => self::TRN, 'currencyaddparty' => 1,
            'branchaddparty' => [$this->home], 'countryaddparty' => 'AE', 'emirateaddparty' => 'SHJ', 'vatregisteredaddparty' => '1',
            'addressaddparty' => 'Shop 3, Gold Souq', 'cityaddparty' => 'Sharjah', 'legalregtypeaddparty' => 'TL',
            'legalregidaddparty' => 'TL-555', 'legalregauthorityaddparty' => 'Sharjah Economic Development',
        ];

        $this->get('/viewparties')->assertOk()->assertSee('name="cityaddparty"', false)->assertSee('name="legalregtypeeditparty"', false)
            ->assertSee('id="peppolideditparty"', false);

        // a registration number without its type is refused
        $this->post('/modals/modaladdparty', ['legalregtypeaddparty' => ''] + $add);
        $this->assertFalse(DB::table('tbl_party')->where('contact_number', $contact)->exists());

        $this->post('/modals/modaladdparty', $add)->assertRedirect();
        $party = DB::table('tbl_party')->where('contact_number', $contact)->where('branch', $this->home)->first();
        $this->assertSame(['Sharjah', 'TL', 'TL-555', 'Sharjah Economic Development'], [$party->city, $party->legal_reg_type, $party->legal_reg_id, $party->legal_reg_authority]);
        $this->assertTrue(PartyEInvoice::ready($party));

        // ajaxedit fills the edit modal with the new columns
        $this->assertSame('Sharjah', $this->get('/ajax/ajaxedit?type=5&id='.$party->id)->assertOk()->json('city'));

        // an edit form without the e-invoicing fields keeps them; with them, they change
        $edit = ['editpartyid' => $party->id, 'partynameeditparty' => 'EIR Classic Dealer', 'typeeditparty' => PartyType::BUSINESS, 'descriptioneditparty' => '',
            'contact_numbereditparty' => $contact, 'emaileditparty' => '', 'trneditparty' => self::TRN, 'currencyeditparty' => 1, 'brancheditparty' => $this->home,
            'countryeditparty' => 'AE', 'emirateeditparty' => 'SHJ', 'vatregisterededitparty' => '1', 'addresseditparty' => 'Shop 3, Gold Souq'];
        $this->post('/modals/modaleditparty', $edit)->assertRedirect();
        $this->assertSame('TL-555', DB::table('tbl_party')->where('id', $party->id)->value('legal_reg_id'));
        $this->post('/modals/modaleditparty', $edit + ['cityeditparty' => '', 'legalregtypeeditparty' => 'EID', 'legalregideditparty' => '784-1'])->assertRedirect();
        $saved = DB::table('tbl_party')->where('id', $party->id)->first();
        $this->assertSame(['', 'EID', '784-1', ''], [$saved->city, $saved->legal_reg_type, $saved->legal_reg_id, $saved->legal_reg_authority]);

        // the list: the badge and the filter of business parties missing data
        $incomplete = $this->party('EIR Incomplete Jewellers', self::TRN, ['city' => '']);
        $this->get('/viewparties')->assertOk()->assertSee('E-invoice ready')->assertSee('E-invoice data missing')->assertSee(PartyEInvoice::FILTER_LABEL);
        $listed = fn ($rows) => array_map(fn ($row) => (int) $row['party']->id, $rows);
        $this->get('/viewparties?einvoice=missing')->assertOk()
            ->assertViewHas('rows', fn ($rows) => in_array($incomplete, $listed($rows), true)
                && ! in_array($this->business, $listed($rows), true) && ! in_array($this->walkIn, $listed($rows), true));
        $this->assertTrue(PartyEInvoice::whereMissing(DB::table('tbl_party'))->where('id', $incomplete)->exists());
        $this->assertFalse(PartyEInvoice::whereMissing(DB::table('tbl_party'))->where('id', $this->business)->exists());
        $this->assertFalse(PartyEInvoice::whereMissing(DB::table('tbl_party'))->where('id', $this->walkIn)->exists());
    }

    public function test_the_filament_pages_save_the_buyer_data_and_filter_it(): void
    {
        $contact = '+97150'.random_int(1000000, 9999999);
        Livewire::test(CreateParty::class)
            ->fillForm([
                'party_name' => 'EIR Panel Dealer', 'type' => PartyType::BUSINESS, 'contact_number' => $contact, 'currency' => 1,
                'branches' => [(string) $this->home], 'country' => 'AE', 'emirate' => 'AUH', 'vat_registered' => true, 'trn' => self::TRN,
                'address' => 'Tower 1, Corniche', 'city' => 'Abu Dhabi', 'legal_reg_type' => 'PAS', 'legal_reg_id' => 'P123', 'legal_reg_country' => 'IN',
            ])
            ->assertSee('0235:1002003004')
            ->assertSee('E-invoice ready')
            ->call('create')
            ->assertHasNoFormErrors();

        $party = DB::table('tbl_party')->where('contact_number', $contact)->where('branch', $this->home)->first();
        $this->assertSame(['Abu Dhabi', 'PAS', 'P123', 'IN'], [$party->city, $party->legal_reg_type, $party->legal_reg_id, $party->legal_reg_country]);

        Livewire::test(EditParty::class, ['record' => $party->id])
            ->assertFormSet(['city' => 'Abu Dhabi', 'legal_reg_type' => 'PAS'])
            ->fillForm(['city' => ''])
            ->assertSee('E-invoice data missing')
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('', DB::table('tbl_party')->where('id', $party->id)->value('city'));

        Livewire::test(ListParties::class)
            ->filterTable('einvoice_missing')
            ->assertCanSeeTableRecords(Party::whereKey([$party->id])->get())
            ->assertCanNotSeeTableRecords(Party::whereKey([$this->business, $this->walkIn])->get());
    }

    // ---------------------------------------------------------------- the settings

    public function test_the_settings_are_saved_on_the_tax_tab_of_both_uis(): void
    {
        $this->assertTrue(EInvoiceSettings::validIban(self::IBAN));
        $this->assertFalse(EInvoiceSettings::validIban('AE070331234567890123457'));

        Livewire::test(GeneralSettings::class)
            ->assertSet('data.einvoice_payment_means', '30')
            ->set('data.einvoice_iban', 'ae07 0331 2345 6789 0123 456')
            ->set('data.einvoice_payment_means', '10')
            ->set('data.einvoice_payment_terms', 30)
            ->set('data.einvoice_unit_piece', 'C62')
            ->set('data.einvoice_send_b2c', true)
            ->call('save')
            ->assertHasNoFormErrors();
        $config = DB::table('tbl_config')->where('id', 1)->first();
        $this->assertSame([self::IBAN, '10', 30, 'C62', 1], [$config->einvoice_iban, $config->einvoice_payment_means, (int) $config->einvoice_payment_terms, $config->einvoice_unit_piece, (int) $config->einvoice_send_b2c]);

        Livewire::test(GeneralSettings::class)->set('data.einvoice_iban', 'AE00 1234')->call('save')->assertHasFormErrors(['einvoice_iban']);
        Livewire::test(GeneralSettings::class)->set('data.einvoice_payment_means', '48')->call('save')->assertHasFormErrors(['einvoice_payment_means']);

        $classic = ['save' => 'save', 'company_name' => cfg('company_name'), 'cookie_lifetime' => 24, 'exchange_rate_accuracy' => 4,
            'weight_accuracy' => 3, 'amount_accuracy' => 2, 'print_language' => 'en', 'country' => 'AE', 'emirate' => 'DXB',
            'einvoice_start_date' => $config->einvoice_start_date, 'einvoice_iban' => '', 'einvoice_payment_means' => '55', 'einvoice_payment_terms' => '7',
            'einvoice_unit_gram' => 'GRM', 'einvoice_unit_piece' => 'H87', 'einvoice_unit_carat' => 'CTM', 'einvoice_send_b2c' => '0'];
        $this->post('/generalset', $classic)->assertRedirect('/generalset');
        $config = DB::table('tbl_config')->where('id', 1)->first();
        $this->assertSame(['', '55', 7, 'H87', 0], [$config->einvoice_iban, $config->einvoice_payment_means, (int) $config->einvoice_payment_terms, $config->einvoice_unit_piece, (int) $config->einvoice_send_b2c]);
        $this->get('/generalset')->assertOk()->assertSee('name="einvoice_iban"', false)->assertSee('Send walk-in (B2C) sales as reporting-only');

        $this->post('/generalset', ['einvoice_unit_carat' => 'XYZ'] + $classic)
            ->assertRedirect('/generalset#tax')->assertSessionHas('generalset_error', 'einvoice_unit_carat');
        $this->post('/generalset', ['einvoice_payment_terms' => '-3'] + $classic)
            ->assertRedirect('/generalset#tax')->assertSessionHas('generalset_error', 'einvoice_payment_terms');
    }

    // ---------------------------------------------------------------- the due date

    public function test_the_due_date_defaults_to_the_payment_terms_and_can_be_edited(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_payment_terms' => 30]);
        app(SiteConfig::class)->refresh();
        $this->assertSame('2032-06-09', EInvoiceSettings::defaultDueDate('2032-05-10'));

        foreach (['createinvoice', 'createinvoice1', 'createinvoice2', 'createinvoicewholesale'] as $page) {
            $this->get('/'.$page.'?branch='.$this->home)->assertOk()->assertSee('name="due_date"', false)->assertSee('Blank = date + 30 days');
        }

        // blank: date + terms
        $this->post('/createinvoice?branch='.$this->home, $this->invoiceForm($this->business))->assertRedirect();
        $this->assertSame('2032-06-09', substr((string) $this->newest('tbl_invoice', $this->business)->due_date, 0, 10));
        // typed
        $this->post('/createinvoice?branch='.$this->home, $this->invoiceForm($this->business, ['due_date' => '20/05/2032']))->assertRedirect();
        $invoice = $this->newest('tbl_invoice', $this->business);
        $this->assertSame('2032-05-20', substr((string) $invoice->due_date, 0, 10));
        // before the invoice date: refused, nothing saved
        $before = (int) DB::table('tbl_invoice')->max('id');
        $this->post('/createinvoice?branch='.$this->home, $this->invoiceForm($this->business, ['due_date' => '01/05/2032']))
            ->assertRedirect()->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'due date cannot be before'));
        $this->assertSame($before, (int) DB::table('tbl_invoice')->max('id'));
        $this->flushSession(); // the refused form's old input

        // the edit pages show it; the Classic edit saves a new one
        foreach (['editinvoice', 'editinvoice1', 'editinvoice2'] as $page) {
            $this->get('/'.$page.'?id='.$invoice->id)->assertOk()->assertSee('value="20/05/2032"', false);
        }
        $edit = ['saveeditinvoice' => '', 'editinvoicebranch' => $this->home, 'exchangerateeditinvoice' => 1, 'credit' => 0]
            + array_diff_key($this->invoiceForm($this->business, ['due_date' => '25/05/2032']), array_flip(['savecreateinvoice', 'createinvoicebranch', 'exchangeratecreateinvoice']));
        $this->post('/editinvoice?id='.$invoice->id, $edit)->assertRedirect();
        $this->assertSame('2032-05-25', substr((string) DB::table('tbl_invoice')->where('id', $invoice->id)->value('due_date'), 0, 10));

        // the panel: shown, changed, refused before the date, blank = date + terms
        Livewire::test(EditInvoice::class, ['record' => $invoice->id])
            ->assertSet('data.due_date', fn ($value) => str_starts_with((string) $value, '2032-05-25'))
            ->set('data.due_date', '2032-05-28')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('2032-05-28', substr((string) DB::table('tbl_invoice')->where('id', $invoice->id)->value('due_date'), 0, 10));
        Livewire::test(EditInvoice::class, ['record' => $invoice->id])->set('data.due_date', '2032-05-01')->call('save')->assertHasErrors(['data.due_date']);
        Livewire::test(EditInvoice::class, ['record' => $invoice->id])->set('data.due_date', null)->call('save')->assertHasNoErrors();
        $this->assertSame('2032-06-09', substr((string) DB::table('tbl_invoice')->where('id', $invoice->id)->value('due_date'), 0, 10));

        // the print does not change
        $this->get('/invoice?id='.$invoice->id)->assertOk()->assertDontSee('Due date')->assertDontSee('09/06/2032');
    }

    // ---------------------------------------------------------------- the credit note reason code

    public function test_the_credit_note_reason_code_is_required_only_while_e_invoicing_is_on(): void
    {
        $date = date('d/m/Y');

        // the rule: a business customer while e-invoicing is on; blank = the code of the chosen reason
        $this->assertTrue(ReturnNote::reasonCodeRequired($date, $this->business));
        $this->assertFalse(ReturnNote::reasonCodeRequired($date, $this->walkIn));
        $this->assertFalse(ReturnNote::reasonCodeRequired(date('d/m/Y', strtotime('-90 days')), $this->business), 'before the start date');
        $this->assertSame('DL8.61.1.D', ReturnNote::reasonCode(['reason' => 'Goods returned by customer']));
        $this->assertSame('DL8.61.1.A', ReturnNote::reasonCode(['reason' => 'Sale cancelled']));
        $this->assertNull(ReturnNote::reasonCode(['reason' => 'Other']));
        $this->assertSame('VD', ReturnNote::reasonCode(['reason' => 'Other', 'credit_note_reason_code' => 'VD']));
        $this->assertNotNull(ReturnNote::reasonCodeError(['date' => $date, 'reason' => 'Other'], $this->business));
        $this->assertNull(ReturnNote::reasonCodeError(['date' => $date, 'reason' => 'Other'], $this->walkIn));
        $this->assertNotNull(ReturnNote::reasonCodeError(['date' => $date, 'credit_note_reason_code' => 'DL8.61.1.Z'], $this->walkIn));

        // the Classic page has the picker; a business return with "Other" and no code is refused
        $this->get('/entersalesreturn?branch='.$this->home)->assertOk()->assertSee('name="credit_note_reason_code"', false)->assertSee('DL8.61.1.D');
        $before = (int) DB::table('tbl_sales_return')->max('id');
        $this->post('/entersalesreturn?branch='.$this->home, $this->returnForm($this->business, ['reason' => 'Other']))
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'credit note reason code'));
        $this->assertSame($before, (int) DB::table('tbl_sales_return')->max('id'));

        $this->post('/entersalesreturn?branch='.$this->home, $this->returnForm($this->business, ['reason' => 'Other', 'credit_note_reason_code' => 'DL8.61.1.E']))->assertRedirect();
        $this->assertSame(['Other', 'DL8.61.1.E'], [$this->newest('tbl_sales_return', $this->business)->reason, $this->newest('tbl_sales_return', $this->business)->credit_note_reason_code]);
        $this->post('/entersalesreturn?branch='.$this->home, $this->returnForm($this->business, ['reason' => 'Price or weight correction']))->assertRedirect();
        $this->assertSame('DL8.61.1.C', $this->newest('tbl_sales_return', $this->business)->credit_note_reason_code);
        // a walk-in return needs none
        $this->post('/entersalesreturn?branch='.$this->home, $this->returnForm($this->walkIn, ['reason' => 'Other']))->assertRedirect();
        $this->assertNull($this->newest('tbl_sales_return', $this->walkIn)->credit_note_reason_code);

        // e-invoicing off: not required
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_start_date' => null]);
        app(SiteConfig::class)->refresh();
        $this->assertFalse(ReturnNote::reasonCodeRequired($date, $this->business));
        $this->post('/entersalesreturn?branch='.$this->home, $this->returnForm($this->business, ['reason' => 'Other', 'salesreturnrefnumber' => 'EIR-OFF']))->assertRedirect();
        $this->assertSame('EIR-OFF', $this->newest('tbl_sales_return', $this->business)->salesreturnrefnumber);

        // the panel form: required for a business customer while on
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_start_date' => date('Y-m-d', strtotime('-60 days'))]);
        app(SiteConfig::class)->refresh();
        Livewire::withQueryParams(['branch' => $this->home])->test(CreateSalesReturn::class)
            ->fillForm(['party' => $this->business, 'date' => $this->today, 'reason' => 'Other', 'credit_note_reason_code' => null])
            ->call('create')
            ->assertHasFormErrors(['credit_note_reason_code' => 'required']);
        Livewire::withQueryParams(['branch' => $this->home])->test(CreateSalesReturn::class)
            ->fillForm(['party' => $this->walkIn, 'date' => $this->today, 'reason' => 'Other', 'credit_note_reason_code' => null])
            ->call('create')
            ->assertHasNoFormErrors(['credit_note_reason_code']);
        Livewire::withQueryParams(['branch' => $this->home])->test(CreateSalesReturn::class)
            ->assertSet('data.credit_note_reason_code', 'DL8.61.1.D')
            ->set('data.reason', 'Sale cancelled')
            ->assertSet('data.credit_note_reason_code', 'DL8.61.1.A');
    }

    // ---------------------------------------------------------------- readiness

    public function test_what_is_sent_per_type_and_the_b2c_switch(): void
    {
        $invoice = $this->invoice($this->business);
        $walkIn = $this->invoice($this->walkIn);
        $return = $this->salesReturn($this->business, ['credit_note_reason_code' => 'DL8.61.1.D', 'original_invoice_id' => $invoice]);
        $walkInReturn = $this->salesReturn($this->walkIn);
        $debitNote = $this->invoice($this->business, ['SR'], ['debit_note_of' => $invoice]);
        $row = fn (string $type, int $id) => PostedDocument::row($type, $id);

        $this->assertSame(Readiness::INVOICE, Readiness::sendTarget('invoice', $row('invoice', $invoice)));
        $this->assertSame(Readiness::CREDIT_NOTE, Readiness::sendTarget('salesreturn', $row('salesreturn', $return)));
        $this->assertNull(Readiness::sendTarget('invoice', $row('invoice', $walkIn)));
        $this->assertSame(Readiness::NOT_SENT_WALK_IN, Readiness::targetLabel('invoice', $row('invoice', $walkIn)));
        $this->assertNull(Readiness::sendTarget('salesreturn', $row('salesreturn', $walkInReturn)));
        $this->assertSame(Readiness::DEBIT_NOTE, Readiness::sendTarget('invoice', $row('invoice', $debitNote)));
        $this->assertSame('Tax debit note', Readiness::targetLabel('invoice', $row('invoice', $debitNote)));
        // purchases without a self-billing agreement: the supplier issues them (EInvoiceSelfBillingTest covers the agreement)
        foreach (['bill' => ['billtype' => 1, 'billtax' => 1], 'expense' => ['taxtype' => 1]] as $type => $extra) {
            $doc = (object) ($extra + ['id' => 1, 'party' => $this->business, 'date' => $this->today]);
            $this->assertNull(Readiness::sendTarget($type, $doc), $type);
            $this->assertSame(Readiness::NOT_SENT_RECEIVED, Readiness::targetLabel($type, $doc), $type);
        }
        $return = (object) ['purchasereturntype' => 1, 'purchasereturntax' => 1, 'id' => 1, 'party' => $this->business, 'date' => $this->today];
        $this->assertSame(Readiness::NOT_SENT_SUPPLIER_CREDIT, Readiness::targetLabel('purchasereturn', $return));
        $this->assertSame([], Readiness::check('invoice', $walkIn), 'not sent: nothing to check');
        $this->assertSame([], Readiness::check('invoice', $debitNote), 'a ready buyer and an existing original');

        // the B2C switch sends walk-in sales and returns as reporting-only
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_send_b2c' => 1]);
        app(SiteConfig::class)->refresh();
        $this->assertSame(Readiness::REPORTING_ONLY, Readiness::sendTarget('invoice', $row('invoice', $walkIn)));
        $this->assertSame(Readiness::REPORTING_ONLY, Readiness::sendTarget('salesreturn', $row('salesreturn', $walkInReturn)));
        $this->assertSame('Reporting only (walk-in)', Readiness::targetLabel('invoice', $row('invoice', $walkIn)));
        $this->assertSame([], Readiness::check('invoice', $walkIn), 'a reporting-only walk-in sale needs no buyer data');
        $this->assertSame(Readiness::DEBIT_NOTE, Readiness::sendTarget('invoice', $row('invoice', $debitNote)), 'a business debit note stays a debit note');
    }

    public function test_the_readiness_messages(): void
    {
        $has = fn (array $messages, string $text) => $this->assertTrue(
            (bool) array_filter($messages, fn ($m) => str_contains($m, $text)), 'expected "'.$text.'" in: '.implode(' | ', $messages));

        // a ready business invoice
        $ready = $this->invoice($this->business);
        $this->assertSame([], Readiness::check('invoice', $ready));

        // the buyer's missing data
        $incomplete = $this->party('EIR Missing Co', '12345', ['address' => '', 'city' => '', 'emirate' => '']);
        $messages = Readiness::check('invoice', $this->invoice($incomplete));
        $has($messages, 'EIR Missing Co is missing a 15-digit TRN');
        foreach (['the address (street)', 'the city', 'the emirate', 'the legal registration'] as $label) {
            $has($messages, $label);
        }

        // lines: no code, a code with no category, reverse charge (GTIN), exempt
        $messages = Readiness::check('invoice', $this->invoice($this->business, ['', 'IG', 'RC', 'EX']));
        $has($messages, 'Line 1 has no tax code');
        $has($messages, 'Line 2: tax code IG has no e-invoice VAT category');
        $has($messages, 'Line 3 is reverse charge');
        $has($messages, 'Line 4 is exempt');

        // the due date before the invoice date
        $has(Readiness::check('invoice', $this->invoice($this->business, ['SR'], ['due_date' => date('Y-m-d', strtotime('-1 day'))])), 'due date is before the invoice date');

        // the settings: IBAN with credit transfer, the payment means, the units
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_iban' => '', 'einvoice_unit_carat' => '']);
        app(SiteConfig::class)->refresh();
        PostedDocument::forget();
        $messages = Readiness::check('invoice', $ready);
        $has($messages, 'enter the shop\'s IBAN');
        $has($messages, 'unit code of carat');
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_payment_means' => '10', 'einvoice_unit_carat' => 'CTM']);
        app(SiteConfig::class)->refresh();
        $this->assertSame([], Readiness::check('invoice', $ready), 'cash needs no IBAN');

        // credit notes: the reason code and the original invoice (none with VD)
        $messages = Readiness::check('salesreturn', $this->salesReturn($this->business));
        $has($messages, 'credit note reason code');
        $has($messages, 'original invoice');
        $this->assertSame([], Readiness::check('salesreturn', $this->salesReturn($this->business, ['credit_note_reason_code' => 'VD'])));
        $this->assertSame([], Readiness::check('salesreturn', $this->salesReturn($this->business, ['credit_note_reason_code' => 'DL8.61.1.D', 'original_invoice_id' => $ready])));

        // provider-only checks are listed apart and named "ASP": the connector in use always wants a due date (PINT-AE only when due)
        $this->assertSame(['due_date_always'], WafeqProvider::CHECKS);
        $noDate = (object) ['id' => 0, 'party' => $this->business, 'date' => null, 'due_date' => null];
        $this->assertSame(['ASP: the invoice needs a due date.'], Readiness::providerChecks('invoice', $noDate, Readiness::INVOICE));
        config(['einvoice.provider' => 'other']);
        $this->assertSame([], Readiness::providerChecks('invoice', $noDate, Readiness::INVOICE));
        // an older invoice without a due date falls back to date + terms
        $this->assertSame($this->today, Readiness::dueDate((object) ['date' => $this->today, 'due_date' => null]));
    }

    public function test_the_register_and_the_view_pages_show_it(): void
    {
        $incomplete = $this->party('EIR Register Missing', self::TRN, ['city' => ''] + $this->readyData());
        $notReady = $this->invoice($incomplete);
        $ready = $this->invoice($this->business);
        $walkIn = $this->invoice($this->walkIn);

        $this->get('/einvoicing?status=all&party='.$incomplete)->assertOk()
            ->assertSee('Sent as')->assertSee('Tax invoice')->assertSee('Not ready (1)')->assertSee('EIR Register Missing is missing the city', false);
        $this->get('/einvoicing?status=all&party='.$this->walkIn)->assertOk()->assertSee(Readiness::NOT_SENT_WALK_IN)->assertDontSee('Not ready (');

        Livewire::withQueryParams(['status' => 'all', 'party' => $incomplete])->test(EInvoicing::class)
            ->assertSee('Sent as')->assertSee('Tax invoice')->assertSee('Not ready (1)');

        $this->get('/viewinvoice?id='.$notReady)->assertOk()->assertSee('Tax invoice')->assertSee('Not ready (1)');
        $this->get('/viewinvoice?id='.$ready)->assertOk()->assertSee('Tax invoice')->assertDontSee('Not ready (');
        $this->get('/viewinvoice?id='.$walkIn)->assertOk()->assertSee(Readiness::NOT_SENT_WALK_IN);

        Livewire::test(ViewInvoice::class, ['record' => $notReady])->assertSee('Tax invoice')->assertSee('Not ready (1)');
    }
}
