<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\EInvoicing;
use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Expenses\Pages\ViewExpense;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Parties\Pages\CreateParty;
use App\Filament\Resources\Parties\Pages\EditParty;
use App\Filament\Resources\PurchaseReturns\Pages\CreatePurchaseReturn;
use App\Filament\Resources\PurchaseReturns\Pages\EditPurchaseReturn;
use App\Filament\Resources\PurchaseReturns\Pages\ViewPurchaseReturn;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnWriter;
use App\Models\PartyType;
use App\Models\Role;
use App\Models\User;
use App\Services\EInvoice\Provider\WafeqProvider;
use App\Services\EInvoice\Readiness;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\EInvoiceUi;
use App\Support\LegacyAccess;
use App\Support\PartyEInvoice;
use App\Support\PostedDocument;
use App\Support\ReturnNote;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * E-invoicing W0, purchases and debit notes ("not just for sale"): the party's self-billing agreement in the
 * e-invoicing block of both UIs, what a purchase bill / expense / purchase return / sales debit note goes out
 * as (App\Services\EInvoice\Readiness::sendTarget()), the supplier readiness checks, the register's Direction
 * filter and the "Sent as" badge of the view pages.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/EInvoiceSelfBillingTest.php
 */
class EInvoiceSelfBillingTest extends TestCase
{
    use InsertsLegacyRows;

    private const TRN = '100200300400503';

    private User $admin;

    private int $home;

    private int $item;

    private int $customer;

    /** A supplier with a self-billing agreement from 30 days ago, open-ended, and complete seller data. */
    private int $supplier;

    /** A supplier without an agreement. */
    private int $plain;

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
            'einvoice_iban' => 'AE070331234567890123456', 'einvoice_payment_means' => '30', 'einvoice_payment_terms' => 0,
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
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'ESB-BAR', 'description' => 'ESB bar', 'standard_purity' => 0.999, 'actual_purity' => 0.999, 'barcodeable' => 2, 'taxable' => 1]);
        $this->customer = $this->party('ESB Buyer Trading LLC', self::TRN, $this->readyData());
        $this->supplier = $this->party('ESB Self-billed Refinery LLC', self::TRN, $this->readyData() + $this->agreement());
        $this->plain = $this->party('ESB Ordinary Supplier LLC', self::TRN, $this->readyData());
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

    /** @return array<string, string> complete party data (buyer or seller) */
    private function readyData(): array
    {
        return ['address' => 'Plot 9, Jebel Ali', 'city' => 'Dubai', 'country' => 'AE', 'emirate' => 'DXB',
            'legal_reg_type' => 'TL', 'legal_reg_id' => 'CN-1122334', 'legal_reg_authority' => 'Dubai Economy and Tourism'];
    }

    private function agreement(?string $from = null, ?string $to = null): array
    {
        return ['self_billing_ref' => 'SBA-ESB-1', 'self_billing_from' => $from ?? date('Y-m-d', strtotime('-30 days')), 'self_billing_to' => $to];
    }

    private function party(string $name, string $trn, array $extra = []): int
    {
        return $this->row('tbl_party', $extra + ['party_name' => $name, 'type' => PartyType::BUSINESS, 'contact_number' => 'ESB-'.uniqid(), 'currency' => 1,
            'branch' => $this->home, 'trn' => $trn, 'country' => 'AE', 'vat_registered' => $trn !== '' ? 1 : 0]);
    }

    private function bill(int $party, array $codes = ['SR'], ?string $date = null): int
    {
        $id = $this->row('tbl_bill', ['billtype' => 1, 'billtax' => 1, 'date' => $date ?? $this->today, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 10, 'subtotal' => 400, 'vat' => 20, 'total' => 420, 'subtotalmaking' => 400, 'totalmaking' => 420, 'roundoff' => 0, 'branch' => $this->home, 'billrefnumber' => 'ESB-SUP']);
        foreach ($codes as $code) {
            $this->row('tbl_bill_details', ['bill_id' => $id, 'item_id' => $this->item, 'description' => 'Grams bought', 'quantity' => 1, 'gweight' => 10, 'pweight' => 10,
                'subtotal' => 400, 'vat' => 20, 'total' => 420, 'totalmaking' => 400, 'branch' => $this->home, 'vat_code' => $code, 'vat_rate' => 5]);
        }

        return $id;
    }

    private function purchaseReturn(int $party, int $originalBill = 0, ?string $date = null, array $extra = []): int
    {
        $id = $this->row('tbl_purchase_return', $extra + ['purchasereturntype' => 1, 'purchasereturntax' => 1, 'date' => $date ?? $this->today, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 3, 'subtotal' => 150, 'vat' => 7.5, 'total' => 157.5, 'subtotalmaking' => 150, 'totalmaking' => 157.5, 'roundoff' => 0, 'branch' => $this->home,
            'original_bill_id' => $originalBill]);
        $this->row('tbl_purchase_return_details', ['purchasereturn_id' => $id, 'item_id' => $this->item, 'item_details_id' => 0, 'description' => 'Grams to supplier', 'quantity' => 1,
            'gweight' => 3, 'pweight' => 3, 'subtotal' => 150, 'vat' => 7.5, 'total' => 157.5, 'totalmaking' => 150, 'branch' => $this->home, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    /** An expense cheque with one line per code (SR lines carry 5 VAT). */
    private function expense(int $party, array $codes = ['SR'], ?string $date = null): int
    {
        $vat = 5 * count(array_filter($codes, fn ($c) => $c === 'SR'));
        $id = $this->row('tbl_expense_main', ['taxtype' => 1, 'date' => $date ?? $this->today, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'memo' => 'Assay fees', 'subtotal' => 100 * count($codes), 'vat' => $vat, 'total' => 100 * count($codes) + $vat, 'branch' => $this->home, 'expense_account' => 1, 'closeschemedetailsidpaid' => 0]);
        foreach ($codes as $code) {
            $this->row('tbl_expense', ['expense_id' => $id, 'taxtype' => 1, 'date' => $date ?? $this->today, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
                'bank_account' => 1, 'memo' => 'Assay fees', 'subtotal' => 100, 'vat' => $code === 'SR' ? 5 : 0, 'total' => $code === 'SR' ? 105 : 100,
                'vat_code' => $code, 'vat_rate' => $code === 'SR' ? 5 : 0, 'closeschemedetailsidpaid' => 0]);
        }

        return $id;
    }

    private function invoice(int $party, array $extra = []): int
    {
        $id = $this->row('tbl_invoice', $extra + ['invoicetype' => 2, 'invoicetax' => 1, 'date' => $this->today, 'party' => $party,
            'currency' => 1, 'exchangerate' => 1, 'totalquantity' => 1, 'totalgweight' => 10, 'totalpweight' => 10, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050,
            'subtotalmaking' => 100, 'totalmaking' => 100, 'roundoff' => 0, 'branch' => $this->home, 'invoicerefnumber' => 'ESB', 'memo' => '']);
        $this->row('tbl_invoice_details', ['invoice_id' => $id, 'item_id' => $this->item, 'item_details_id' => 0, 'description' => 'ESB bar', 'quantity' => 1,
            'gweight' => 10, 'pweight' => 10, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'totalmaking' => 100, 'branch' => $this->home, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    private function target(string $type, int $id): ?string
    {
        PostedDocument::forget();

        return Readiness::sendTarget($type, PostedDocument::row($type, $id));
    }

    private function assertHasMessage(array $messages, string $text): void
    {
        $this->assertTrue((bool) array_filter($messages, fn ($m) => str_contains($m, $text)), 'expected "'.$text.'" in: '.implode(' | ', $messages));
    }

    // ---------------------------------------------------------------- the party

    public function test_the_supplier_rules_reuse_the_buyer_checks(): void
    {
        $ready = (object) (['trn' => self::TRN, 'vat_registered' => 1] + $this->readyData() + $this->agreement());
        $this->assertSame([], PartyEInvoice::missingAsSupplier($ready));
        $this->assertSame('Self-billing ready', PartyEInvoice::selfBillingBadge($ready)['label']);
        $this->assertNull(PartyEInvoice::selfBillingBadge(['trn' => self::TRN]), 'no agreement: no badge');

        // a supplier without a TRN is not exempt (unlike a walk-in buyer)
        $missing = PartyEInvoice::missingAsSupplier(['trn' => '', 'country' => 'AE']);
        foreach (['a 15-digit TRN', 'the address (street)', 'the city', 'the emirate', 'the legal registration (type and number)', 'the "VAT registered" tick'] as $label) {
            $this->assertContains($label, $missing);
        }
        $this->assertSame([], PartyEInvoice::missing(['trn' => '']), 'the buyer rule is unchanged');
        $this->assertSame('Self-billing data missing', PartyEInvoice::selfBillingBadge(['city' => ''] + (array) $ready)['label']);
    }

    public function test_the_classic_modals_save_and_clear_the_agreement(): void
    {
        $contact = '+97150'.random_int(1000000, 9999999);
        $add = [
            'partynameaddparty' => 'ESB Classic Refinery', 'typeaddparty' => PartyType::BUSINESS, 'descriptionaddparty' => '',
            'contact_numberaddparty' => $contact, 'emailaddparty' => '', 'trnaddparty' => self::TRN, 'currencyaddparty' => 1,
            'branchaddparty' => [$this->home], 'countryaddparty' => 'AE', 'emirateaddparty' => 'DXB', 'vatregisteredaddparty' => '1',
            'addressaddparty' => 'Plot 9, Jebel Ali', 'cityaddparty' => 'Dubai', 'legalregtypeaddparty' => 'TL',
            'legalregidaddparty' => 'TL-9', 'legalregauthorityaddparty' => 'Dubai Economy and Tourism',
            'selfbillingaddparty' => '1', 'selfbillingrefaddparty' => 'SBA-77', 'selfbillingfromaddparty' => '2026-01-01', 'selfbillingtoaddparty' => '2027-12-31',
        ];

        $this->get('/viewparties')->assertOk()->assertSee('name="selfbillingaddparty"', false)->assertSee('id="selfbillingreadyeditparty"', false)
            ->assertSee('Has Self-billing Agreement');

        $this->post('/modals/modaladdparty', $add)->assertRedirect();
        $party = DB::table('tbl_party')->where('contact_number', $contact)->where('branch', $this->home)->first();
        $this->assertSame(['SBA-77', '2026-01-01', '2027-12-31'], [$party->self_billing_ref, $party->self_billing_from, $party->self_billing_to]);

        $edit = ['editpartyid' => $party->id, 'partynameeditparty' => 'ESB Classic Refinery', 'typeeditparty' => PartyType::BUSINESS, 'descriptioneditparty' => '',
            'contact_numbereditparty' => $contact, 'emaileditparty' => '', 'trneditparty' => self::TRN, 'currencyeditparty' => 1, 'brancheditparty' => $this->home,
            'countryeditparty' => 'AE', 'emirateeditparty' => 'DXB', 'vatregisterededitparty' => '1', 'addresseditparty' => 'Plot 9, Jebel Ali',
            'selfbillingrefeditparty' => 'SBA-77', 'selfbillingfromeditparty' => '2026-01-01', 'selfbillingtoeditparty' => ''];

        // "Yes" keeps it (the end date is now open)
        $this->post('/modals/modaleditparty', $edit + ['selfbillingeditparty' => '1'])->assertRedirect();
        $saved = DB::table('tbl_party')->where('id', $party->id)->first();
        $this->assertSame(['SBA-77', '2026-01-01', null], [$saved->self_billing_ref, $saved->self_billing_from, $saved->self_billing_to]);

        // "Yes" without the reference is refused
        $this->post('/modals/modaleditparty', ['selfbillingrefeditparty' => ''] + $edit + ['selfbillingeditparty' => '1']);
        $this->assertSame('SBA-77', DB::table('tbl_party')->where('id', $party->id)->value('self_billing_ref'));

        // "No" clears the three fields, whatever the hidden inputs still hold
        $this->post('/modals/modaleditparty', $edit + ['selfbillingeditparty' => '0'])->assertRedirect();
        $saved = DB::table('tbl_party')->where('id', $party->id)->first();
        $this->assertSame(['', null, null], [$saved->self_billing_ref, $saved->self_billing_from, $saved->self_billing_to]);
    }

    public function test_the_filament_form_saves_and_clears_the_agreement(): void
    {
        $contact = '+97150'.random_int(1000000, 9999999);
        Livewire::test(CreateParty::class)
            ->fillForm([
                'party_name' => 'ESB Panel Refinery', 'type' => PartyType::BUSINESS, 'contact_number' => $contact, 'currency' => 1,
                'branches' => [(string) $this->home], 'country' => 'AE', 'emirate' => 'DXB', 'vat_registered' => true, 'trn' => self::TRN,
                'address' => 'Plot 9, Jebel Ali', 'city' => 'Dubai', 'legal_reg_type' => 'TL', 'legal_reg_id' => 'TL-9', 'legal_reg_authority' => 'DET',
                'self_billing' => true, 'self_billing_ref' => 'SBA-88', 'self_billing_from' => '2026-02-01', 'self_billing_to' => '2027-01-31',
            ])
            ->assertSee('Self-billing ready')
            ->call('create')
            ->assertHasNoFormErrors();
        $party = DB::table('tbl_party')->where('contact_number', $contact)->where('branch', $this->home)->first();
        $this->assertSame(['SBA-88', '2026-02-01', '2027-01-31'], [$party->self_billing_ref, $party->self_billing_from, $party->self_billing_to]);

        // "Yes" needs the reference and the start date
        Livewire::test(EditParty::class, ['record' => $party->id])
            ->assertFormSet(['self_billing' => true, 'self_billing_ref' => 'SBA-88'])
            ->fillForm(['self_billing_ref' => ''])
            ->call('save')
            ->assertHasFormErrors(['self_billing_ref']);

        // a supplier missing data shows it
        Livewire::test(EditParty::class, ['record' => $party->id])
            ->fillForm(['city' => ''])
            ->assertSee('Self-billing data missing');

        // "No" clears it
        Livewire::test(EditParty::class, ['record' => $party->id])
            ->fillForm(['self_billing' => false])
            ->call('save')
            ->assertHasNoFormErrors();
        $saved = DB::table('tbl_party')->where('id', $party->id)->first();
        $this->assertSame(['', null, null], [$saved->self_billing_ref, $saved->self_billing_from, $saved->self_billing_to]);
        Livewire::test(EditParty::class, ['record' => $party->id])->assertFormSet(['self_billing' => false]);
    }

    // ---------------------------------------------------------------- what is sent

    public function test_purchases_are_self_billed_only_under_a_valid_agreement(): void
    {
        $expired = $this->party('ESB Expired Agreement LLC', self::TRN, $this->readyData()
            + $this->agreement(date('Y-m-d', strtotime('-90 days')), date('Y-m-d', strtotime('-10 days'))));
        $future = $this->party('ESB Future Agreement LLC', self::TRN, $this->readyData() + $this->agreement(date('Y-m-d', strtotime('+5 days'))));

        // valid on the date
        $this->assertSame(Readiness::SELF_BILLED_INVOICE, $this->target('bill', $this->bill($this->supplier)));
        $this->assertSame(Readiness::SELF_BILLED_INVOICE, $this->target('expense', $this->expense($this->supplier)));
        $this->assertSame(Readiness::SELF_BILLED_CREDIT_NOTE, $this->target('purchasereturn', $this->purchaseReturn($this->supplier)));
        $bill = $this->bill($this->supplier);
        $this->assertSame('Self-billed invoice', Readiness::targetLabel('bill', PostedDocument::row('bill', $bill)));
        $this->assertSame('Self-billed credit note', Readiness::targetLabel('purchasereturn', PostedDocument::row('purchasereturn', $this->purchaseReturn($this->supplier))));
        // a bill dated before the agreement started is received
        $this->assertNull($this->target('bill', $this->bill($this->supplier, ['SR'], date('Y-m-d', strtotime('-40 days')))));

        // expired, not yet started, absent: the supplier issues it
        foreach ([$expired, $future, $this->plain] as $party) {
            $b = $this->bill($party);
            $this->assertNull($this->target('bill', $b));
            $this->assertSame(Readiness::NOT_SENT_RECEIVED, Readiness::targetLabel('bill', PostedDocument::row('bill', $b)));
            $this->assertSame(Readiness::NOT_SENT_RECEIVED, Readiness::targetLabel('expense', PostedDocument::row('expense', $this->expense($party))));
            $r = $this->purchaseReturn($party);
            $this->assertNull($this->target('purchasereturn', $r));
            $this->assertSame(Readiness::NOT_SENT_SUPPLIER_CREDIT, Readiness::targetLabel('purchasereturn', PostedDocument::row('purchasereturn', $r)));
            $this->assertSame([], Readiness::check('bill', $b), 'not sent: nothing to check');
        }

        // an expense whose header names no party takes its line's supplier
        $headless = $this->expense($this->supplier);
        DB::table('tbl_expense_main')->where('id', $headless)->update(['party' => 0]);
        $this->assertSame(Readiness::SELF_BILLED_INVOICE, $this->target('expense', $headless));
    }

    public function test_a_sales_debit_note_is_sent_as_a_debit_note_referencing_the_original(): void
    {
        $original = $this->invoice($this->customer);
        $debitNote = $this->invoice($this->customer, ['debit_note_of' => $original]);

        $this->assertSame(Readiness::DEBIT_NOTE, $this->target('invoice', $debitNote));
        $this->assertSame(Readiness::DEBIT_NOTE, $this->target('debitnote', $debitNote));
        $this->assertSame('Tax debit note', Readiness::targetLabel('invoice', PostedDocument::row('invoice', $debitNote)));
        $this->assertSame([], Readiness::check('invoice', $debitNote));

        // the original must exist
        DB::table('tbl_invoice')->where('id', $debitNote)->update(['debit_note_of' => 999999999]);
        PostedDocument::forget();
        $this->assertHasMessage(Readiness::check('invoice', $debitNote), 'original invoice no longer exists');

        // the buyer checks apply
        $incomplete = $this->party('ESB Debit Missing Co', self::TRN, ['city' => ''] + $this->readyData());
        $this->assertHasMessage(Readiness::check('invoice', $this->invoice($incomplete, ['debit_note_of' => $original])), 'ESB Debit Missing Co is missing the city');

        // a walk-in debit note follows the walk-in rule
        $walkIn = $this->party('ESB Walk-in', '', ['type' => PartyType::RETAIL]);
        $this->assertNull($this->target('invoice', $this->invoice($walkIn, ['debit_note_of' => $original])));

        // the provider's own handling is a note, not a neutral rule
        $this->assertArrayNotHasKey(Readiness::DEBIT_NOTE, array_flip(WafeqProvider::CHECKS));
        $this->assertStringContainsString('no debit-note type — sent as a tax invoice referencing the original invoice', (string) Readiness::providerNote(Readiness::DEBIT_NOTE));
        $this->assertStringStartsWith('ASP: ', (string) Readiness::providerNote(Readiness::DEBIT_NOTE));
        $this->assertNull(Readiness::providerNote(Readiness::INVOICE));
        config(['einvoice.provider' => 'other']);
        $this->assertNull(Readiness::providerNote(Readiness::DEBIT_NOTE));
    }

    // ---------------------------------------------------------------- readiness

    public function test_the_self_billed_readiness_messages(): void
    {
        // a ready supplier, SR lines, the original bill self-billed: nothing to fix
        $bill = $this->bill($this->supplier);
        $this->assertSame([], Readiness::check('bill', $bill));
        $this->assertSame([], Readiness::check('purchasereturn', $this->purchaseReturn($this->supplier, $bill, null, ['credit_note_reason_code' => 'DL8.61.1.D'])));
        $this->assertSame([], Readiness::check('expense', $this->expense($this->supplier, ['SR', 'OS'])), 'OS lines are out of scope');

        // the supplier's missing data, worded for a supplier
        $incomplete = $this->party('ESB Missing Supplier', '12345', ['address' => '', 'city' => '', 'emirate' => '', 'vat_registered' => 0] + $this->agreement());
        $messages = Readiness::check('bill', $this->bill($incomplete));
        $this->assertHasMessage($messages, 'Supplier ESB Missing Supplier is missing a 15-digit TRN');
        foreach (['the address (street)', 'the city', 'the emirate', 'the legal registration', 'the "VAT registered" tick'] as $label) {
            $this->assertHasMessage($messages, $label);
        }

        // lines: no code, no category, reverse charge
        $messages = Readiness::check('bill', $this->bill($this->supplier, ['SR', '', 'IG', 'RC']));
        $this->assertHasMessage($messages, 'Line 2 has no tax code');
        $this->assertHasMessage($messages, 'Line 3: tax code IG has no e-invoice VAT category');
        $this->assertHasMessage($messages, 'Line 4 is reverse charge');

        // units come from the settings
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_unit_gram' => '']);
        app(SiteConfig::class)->refresh();
        $this->assertHasMessage(Readiness::check('bill', $bill), 'unit code of gram');
        $this->assertSame([], Readiness::check('expense', $this->expense($this->supplier)), 'an expense line has no unit');
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_unit_gram' => 'GRM', 'einvoice_iban' => '']);
        app(SiteConfig::class)->refresh();
        $this->assertSame([], Readiness::check('bill', $bill), 'the shop IBAN is not asked on a self-billed invoice');

        // an expense with only out-of-scope lines
        $this->assertHasMessage(Readiness::check('expense', $this->expense($this->supplier, ['OS'])), 'no VAT line');

        // the self-billed credit note needs its original bill, itself self-billed
        $this->assertHasMessage(Readiness::check('purchasereturn', $this->purchaseReturn($this->supplier)), 'Choose the original bill');
        $old = $this->bill($this->supplier, ['SR'], date('Y-m-d', strtotime('-40 days')));
        $this->assertHasMessage(Readiness::check('purchasereturn', $this->purchaseReturn($this->supplier, $old)), 'was not self-billed');
        // a return to a supplier without an agreement is not checked at all
        $this->assertSame([], Readiness::check('purchasereturn', $this->purchaseReturn($this->plain)));

        // the provider-only check: a self-billed invoice also needs a due date (date + terms here)
        $this->assertSame([], Readiness::providerChecks('bill', PostedDocument::row('bill', $bill), Readiness::SELF_BILLED_INVOICE));
        $this->assertSame(['ASP: the invoice needs a due date.'], Readiness::providerChecks('bill', (object) ['id' => 0, 'date' => null], Readiness::SELF_BILLED_INVOICE));
        $this->assertStringContainsString('registered on Peppol', (string) Readiness::providerNote(Readiness::SELF_BILLED_INVOICE));
    }

    // ---------------------------------------------------------------- the purchase return's reason code

    /** A Classic enter / edit purchase return post ($mode 'create' or 'edit'). */
    private function returnForm(int $party, array $extra = [], string $mode = 'create'): array
    {
        return $extra + [
            'save'.$mode.'purchasereturn' => 1, $mode.'purchasereturnbranch' => $this->home, 'party' => $party, 'date' => date('d/m/Y'),
            'purchasereturntax' => 2, 'purchasereturntype' => 2, 'purchasereturnrefnumber' => 'ESB-PR', 'currency' => 1, 'exchangerate'.$mode.'purchasereturn' => 1,
            'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 3.6725, 'roundingamount' => 0, 'reason' => 'Other',
            'item_id' => [$this->item], 'productdetailsid' => [0], 'productdesc' => ['ESB returned'], 'productpurity' => [0.999], 'productqty' => [1],
            'productgweight' => [3], 'productpweight' => [3], 'productunitmaking' => [10], 'producttotalmaking' => [30],
            'productsubtotal' => [30], 'productvat' => [0], 'producttotal' => [30], 'productbarcodeable' => [2],
            'subtotalamountshow' => 30, 'vatamountshow' => 0, 'totalamountshow' => 30, 'totalquantityshow' => 1, 'totalgweightshow' => 3, 'totalpweightshow' => 3,
        ];
    }

    private function newestReturn(int $party): ?object
    {
        return DB::table('tbl_purchase_return')->where('party', $party)->orderByDesc('id')->first();
    }

    public function test_the_purchase_return_reason_code_is_required_only_for_a_self_billed_credit_note(): void
    {
        $date = date('d/m/Y');
        $this->assertTrue(ReturnNote::reasonCodeRequired($date, $this->supplier, 'bill'));
        $this->assertFalse(ReturnNote::reasonCodeRequired($date, $this->plain, 'bill'), 'no agreement: the supplier issues the credit note');
        $this->assertFalse(ReturnNote::reasonCodeRequired(date('d/m/Y', strtotime('-40 days')), $this->supplier, 'bill'), 'before the agreement started');
        $this->assertFalse(ReturnNote::reasonCodeRequired(date('d/m/Y', strtotime('-90 days')), $this->supplier, 'bill'), 'before the start date');
        $this->assertFalse(ReturnNote::reasonCodeRequired($date, $this->customer, 'bill'), 'a TRN alone does not make a purchase return sent');
        $this->assertSame('DL8.61.1.D', ReturnNote::reasonCode(['reason' => 'Wrong item received']));
        $this->assertSame('DL8.61.1.D', ReturnNote::reasonCode(['reason' => 'Purity or quality not as agreed']));
        $this->assertSame('DL8.61.1.C', ReturnNote::reasonCode(['reason' => 'Price or weight correction']));
        $this->assertNull(ReturnNote::reasonCode(['reason' => 'Other']));
        $this->assertNotNull(ReturnNote::purchaseReturnError(['date' => $date, 'reason' => 'Other'], $this->supplier));
        $this->assertNull(ReturnNote::purchaseReturnError(['date' => $date, 'reason' => 'Other'], $this->plain));
        $this->assertNotNull(ReturnNote::purchaseReturnError(['date' => $date, 'credit_note_reason_code' => 'DL8.61.1.Z'], $this->plain));

        // Classic enter page: the picker; a self-billed return with "Other" and no code is refused
        $this->get('/enterpurchasereturn?branch='.$this->home)->assertOk()->assertSee('name="credit_note_reason_code"', false)
            ->assertSee('Credit Note Reason Code')->assertSee('a supplier with a self-billing agreement');
        $before = (int) DB::table('tbl_purchase_return')->max('id');
        $this->post('/enterpurchasereturn?branch='.$this->home, $this->returnForm($this->supplier))
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'credit note reason code'));
        $this->assertSame($before, (int) DB::table('tbl_purchase_return')->max('id'));

        $this->post('/enterpurchasereturn?branch='.$this->home, $this->returnForm($this->supplier, ['credit_note_reason_code' => 'DL8.61.1.E']))->assertRedirect();
        $saved = $this->newestReturn($this->supplier);
        $this->assertSame(['Other', 'DL8.61.1.E'], [$saved->reason, $saved->credit_note_reason_code]);
        $this->post('/enterpurchasereturn?branch='.$this->home, $this->returnForm($this->supplier, ['reason' => 'Price or weight correction']))->assertRedirect();
        $this->assertSame('DL8.61.1.C', $this->newestReturn($this->supplier)->credit_note_reason_code, 'blank = the code of the reason');
        // a supplier without an agreement needs none
        $this->post('/enterpurchasereturn?branch='.$this->home, $this->returnForm($this->plain))->assertRedirect();
        $this->assertNull($this->newestReturn($this->plain)->credit_note_reason_code);

        // Classic edit page: the stored code is selected; clearing it under the agreement is refused; a new code saves
        $this->get('/editpurchasereturn?id='.$saved->id)->assertOk()->assertSee('name="credit_note_reason_code"', false)
            ->assertSee('<option value="DL8.61.1.E" selected', false);
        $this->post('/editpurchasereturn?id='.$saved->id, $this->returnForm($this->supplier, ['credit_note_reason_code' => ''], 'edit'))
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'credit note reason code'));
        $this->assertSame('DL8.61.1.E', DB::table('tbl_purchase_return')->where('id', $saved->id)->value('credit_note_reason_code'));
        $this->post('/editpurchasereturn?id='.$saved->id, $this->returnForm($this->supplier, ['credit_note_reason_code' => 'VD'], 'edit'))->assertRedirect();
        $this->assertSame('VD', DB::table('tbl_purchase_return')->where('id', $saved->id)->value('credit_note_reason_code'));

        // e-invoicing off: not required
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_start_date' => null]);
        app(SiteConfig::class)->refresh();
        $this->assertFalse(ReturnNote::reasonCodeRequired($date, $this->supplier, 'bill'));
        $this->post('/enterpurchasereturn?branch='.$this->home, $this->returnForm($this->supplier, ['purchasereturnrefnumber' => 'ESB-OFF']))->assertRedirect();
        $this->assertSame('ESB-OFF', $this->newestReturn($this->supplier)->purchasereturnrefnumber);
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_start_date' => date('Y-m-d', strtotime('-60 days'))]);
        app(SiteConfig::class)->refresh();
    }

    public function test_the_panel_purchase_return_form_has_the_reason_code(): void
    {
        // the code follows the reason until one is chosen
        Livewire::withQueryParams(['branch' => $this->home])->test(CreatePurchaseReturn::class)
            ->assertSee('Credit Note Reason Code')
            ->assertSet('data.credit_note_reason_code', 'DL8.61.1.D')
            ->set('data.reason', 'Price or weight correction')
            ->assertSet('data.credit_note_reason_code', 'DL8.61.1.C');

        // required for a supplier with an agreement, not for one without
        Livewire::withQueryParams(['branch' => $this->home])->test(CreatePurchaseReturn::class)
            ->fillForm(['party' => $this->supplier, 'date' => $this->today, 'reason' => 'Other', 'credit_note_reason_code' => null])
            ->call('create')
            ->assertHasFormErrors(['credit_note_reason_code' => 'required']);
        Livewire::withQueryParams(['branch' => $this->home])->test(CreatePurchaseReturn::class)
            ->fillForm(['party' => $this->plain, 'date' => $this->today, 'reason' => 'Other', 'credit_note_reason_code' => null])
            ->call('create')
            ->assertHasNoFormErrors(['credit_note_reason_code']);

        // the writer refuses it server-side too
        try {
            PurchaseReturnWriter::create(['party' => $this->supplier, 'date' => $this->today, 'reason' => 'Other', 'branch' => $this->home, 'details' => []]);
            $this->fail('a self-billed purchase return without the reason code was saved');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.credit_note_reason_code', $e->errors());
        }
        $headers = PurchaseReturnWriter::headerColumns(['party' => $this->supplier, 'date' => $this->today, 'reason' => 'Other', 'credit_note_reason_code' => 'DL8.61.1.B']);
        $this->assertSame('DL8.61.1.B', $headers['credit_note_reason_code']);

        // the edit form loads, changes and refuses to clear it
        $return = $this->purchaseReturn($this->supplier, $this->bill($this->supplier), null, ['reason' => 'Other', 'credit_note_reason_code' => 'DL8.61.1.E']);
        // the panel picks a non-barcode item by its id (ReturnItemPicker::encodeNonBarcode)
        DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $return)->update(['item_details_id' => $this->item]);
        Livewire::test(EditPurchaseReturn::class, ['record' => $return])
            ->assertSet('data.credit_note_reason_code', 'DL8.61.1.E')
            ->fillForm(['credit_note_reason_code' => null])
            ->call('save')
            ->assertHasFormErrors(['credit_note_reason_code' => 'required']);
        Livewire::test(EditPurchaseReturn::class, ['record' => $return])
            ->fillForm(['credit_note_reason_code' => 'DL8.61.1.A'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('DL8.61.1.A', DB::table('tbl_purchase_return')->where('id', $return)->value('credit_note_reason_code'));
    }

    public function test_the_purchase_return_reason_code_in_readiness_and_on_the_view_pages(): void
    {
        $bill = $this->bill($this->supplier);
        $missing = $this->purchaseReturn($this->supplier, $bill);
        $this->assertSame(['Choose the credit note reason code (edit the purchase return).'], Readiness::check('purchasereturn', $missing));
        $this->assertHasMessage(Readiness::check('purchasereturn', $this->purchaseReturn($this->supplier, $bill, null, ['credit_note_reason_code' => 'XX'])), 'XX is not a valid code');
        $this->assertSame([], Readiness::check('purchasereturn', $this->purchaseReturn($this->supplier, 0, null, ['credit_note_reason_code' => 'VD'])), 'a volume discount credits no single bill');
        $this->assertSame([], Readiness::check('purchasereturn', $this->purchaseReturn($this->plain)), 'not sent: no reason code asked');

        // the view pages show the code with its label only when set
        $coded = $this->purchaseReturn($this->supplier, $bill, null, ['credit_note_reason_code' => 'DL8.61.1.D']);
        $label = 'D — Goods returned and the price refunded (in full or in part)';
        $this->get('/viewpurchasereturn?id='.$coded)->assertOk()->assertSee('Credit Note Reason Code')->assertSee($label);
        $this->get('/viewpurchasereturn?id='.$missing)->assertOk()->assertDontSee('Credit Note Reason Code')->assertSee('Choose the credit note reason code', false);
        Livewire::test(ViewPurchaseReturn::class, ['record' => $coded])->assertSee('Credit Note Reason Code')->assertSee($label);
        Livewire::test(ViewPurchaseReturn::class, ['record' => $missing])->assertDontSee('Credit Note Reason Code');

        // the prints are unchanged
        $this->get('/admin/print/debit-note/'.$coded)->assertOk()->assertDontSee('DL8.61.1.D')->assertDontSee('Credit Note Reason Code');
    }

    // ---------------------------------------------------------------- the screens

    public function test_the_register_direction_filter_and_the_view_pages(): void
    {
        $bill = $this->bill($this->supplier);
        $expense = $this->expense($this->supplier);
        $return = $this->purchaseReturn($this->supplier, $bill);
        $original = $this->invoice($this->customer);
        $debitNote = $this->invoice($this->customer, ['debit_note_of' => $original]);
        $received = $this->bill($this->plain);

        // the filter: sales / purchases, a type outside the direction is ignored
        $types = fn (array $input) => EInvoiceUi::query(EInvoiceUi::filters($input + ['status' => 'all']))->pluck('doc_type')->unique()->sort()->values()->all();
        $purchases = $types(['direction' => 'purchases']);
        $this->assertSame([], array_diff($purchases, EInvoiceUi::DIRECTION_TYPES['purchases']));
        $this->assertContains('bill', $purchases);
        $sales = $types(['direction' => 'sales']);
        $this->assertSame([], array_diff($sales, EInvoiceUi::DIRECTION_TYPES['sales']));
        $this->assertContains('debitnote', $sales);
        $this->assertSame(['bill'], $types(['direction' => 'purchases', 'type' => 'bill']));
        $this->assertSame([], array_diff($types(['direction' => 'purchases', 'type' => 'invoice']), EInvoiceUi::DIRECTION_TYPES['purchases']));
        $this->assertSame(['bill', 'expense', 'purchasereturn'], array_keys(EInvoiceUi::typeOptions('purchases')));

        // Classic register
        $this->get('/einvoicing?status=all&direction=purchases&party='.$this->supplier)->assertOk()
            ->assertSee('Direction')->assertSee('Self-billed invoice')->assertSee('Self-billed credit note')->assertSee('registered on Peppol');
        $this->get('/einvoicing?status=all&direction=purchases&party='.$this->plain)->assertOk()->assertSee(Readiness::NOT_SENT_RECEIVED);
        $this->get('/einvoicing?status=all&direction=sales&party='.$this->customer)->assertOk()
            ->assertSee('Tax debit note')->assertSee('no debit-note type')->assertDontSee('Self-billed invoice');
        $this->get('/einvoicing?status=all&direction=sales&party='.$this->supplier)->assertOk()->assertDontSee('Self-billed invoice');

        // panel register
        Livewire::withQueryParams(['status' => 'all', 'direction' => 'purchases', 'party' => $this->supplier])->test(EInvoicing::class)
            ->assertSee('Direction')->assertSee('Self-billed invoice')->assertSee('Self-billed credit note');
        Livewire::withQueryParams(['status' => 'all', 'direction' => 'sales', 'party' => $this->customer])->test(EInvoicing::class)
            ->assertSee('Tax debit note')->assertDontSee('Self-billed invoice');
        Livewire::withQueryParams(['status' => 'all', 'direction' => 'sales', 'type' => 'invoice'])->test(EInvoicing::class)
            ->set('direction', 'purchases')->assertSet('type', null);

        // a supplier missing data: "Not ready" on the register
        DB::table('tbl_party')->where('id', $this->supplier)->update(['city' => '']);
        PostedDocument::forget();
        $this->get('/einvoicing?status=all&direction=purchases&party='.$this->supplier)->assertOk()
            ->assertSee('Not ready (1)')->assertSee('Supplier ESB Self-billed Refinery LLC is missing the city', false);
        DB::table('tbl_party')->where('id', $this->supplier)->update(['city' => 'Dubai']);
        PostedDocument::forget();

        // the view pages, next to the e-invoice badge
        $this->get('/viewbill?id='.$bill)->assertOk()->assertSee('ej-einvoice-badge', false)->assertSee('Self-billed invoice');
        $this->get('/viewbill?id='.$received)->assertOk()->assertSee(Readiness::NOT_SENT_RECEIVED);
        $this->get('/viewexpense?id='.$expense)->assertOk()->assertSee('Self-billed invoice');
        $this->get('/viewpurchasereturn?id='.$return)->assertOk()->assertSee('Self-billed credit note');
        $this->get('/viewinvoice?id='.$debitNote)->assertOk()->assertSee('Tax debit note');

        Livewire::test(ViewBill::class, ['record' => $bill])->assertSee('Self-billed invoice');
        Livewire::test(ViewExpense::class, ['record' => $expense])->assertSee('Self-billed invoice');
        Livewire::test(ViewPurchaseReturn::class, ['record' => $return])->assertSee('Self-billed credit note');
        Livewire::test(ViewInvoice::class, ['record' => $debitNote])->assertSee('Tax debit note');
    }
}
