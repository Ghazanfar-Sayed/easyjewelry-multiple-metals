<?php

namespace Tests\Feature;

use App\Filament\Pages\GeneralSettings;
use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Parties\Pages\CreateParty;
use App\Models\PartyType;
use App\Models\User;
use App\Services\SiteConfig;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A 16th TRN digit, a 21st customs declaration character and a negative import VAT were cut off or
 * stopped by the browser (mask / maxlength / min), so the server's reason never showed. The inputs take
 * what is typed now and the save refuses it with the rule's message, in both UIs (company TRN: General
 * Settings; party TRN: Add / Edit Party; the import details of a bill).
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaLongInputRefusedTest.php
 */
class FtaLongInputRefusedTest extends TestCase
{
    private const SIXTEEN = '1001234567000031';

    private User $admin;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->admin = User::where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_the_classic_inputs_take_a_16th_digit_and_the_save_says_why(): void
    {
        // no mask, no pattern, no maxlength: the 16th digit reaches the server
        $settings = $this->get('/generalset')->assertOk()->getContent();
        $this->assertStringNotContainsString("mask('999999999999999')", $settings);
        $this->assertStringNotContainsString('pattern="\d{15}"', $settings);
        $parties = $this->get('/viewparties')->assertOk()->getContent();
        $this->assertStringNotContainsString("mask('999999999999999')", $parties);
        $this->assertStringContainsString('placeholder="15 digits"', $parties);

        $before = DB::table('tbl_config')->where('id', 1)->value('trn');
        $this->post('/generalset', ['save' => 1, 'company_name' => 'Long TRN LLC', 'trn' => self::SIXTEEN, 'emirate' => 'DXB'])
            ->assertRedirect()->assertSessionHas('swal', fn ($swal) => $swal['text'] === 'The TRN must be exactly 15 digits.');
        $this->assertSame($before, DB::table('tbl_config')->where('id', 1)->value('trn'));

        $contact = '+97150'.random_int(1000000, 9999999);
        $this->post('/modals/modaladdparty', [
            'partynameaddparty' => 'Long TRN Dealer', 'typeaddparty' => PartyType::BUSINESS, 'descriptionaddparty' => '',
            'contact_numberaddparty' => $contact, 'emailaddparty' => '', 'trnaddparty' => self::SIXTEEN,
            'currencyaddparty' => 1, 'branchaddparty' => [$this->branch], 'countryaddparty' => 'AE', 'emirateaddparty' => 'DXB',
            'vatregisteredaddparty' => '1',
        ])->assertRedirect()->assertSessionHas('swal', fn ($swal) => $swal['text'] === 'The TRN must be exactly 15 digits.');
        $this->assertFalse(DB::table('tbl_party')->where('contact_number', $contact)->exists());
    }

    public function test_the_classic_bill_import_fields_say_why(): void
    {
        $page = $this->get('/enterbill?branch='.$this->branch)->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="customsdeclarationno"[^>]*maxlength/', $page);
        $this->assertDoesNotMatchRegularExpression('/min="0"[^>]*name="importvatpaid"/', $page);
        $this->assertStringContainsString('(at most 20 characters)', $page);

        $billId = (int) DB::table('tbl_bill')->max('id') + 1;
        $this->post('/enterbill?branch='.$this->branch, ['saveenterbill' => 1, 'billnumber' => $billId, 'customsdeclarationno' => str_repeat('9', 21)])
            ->assertRedirect()->assertSessionHas('swal', fn ($swal) => $swal['text'] === 'The customs declaration number may be at most 20 characters.');
        $this->post('/enterbill?branch='.$this->branch, ['saveenterbill' => 1, 'billnumber' => $billId, 'customsdeclarationno' => 'DXB-1', 'importvatpaid' => '-1'])
            ->assertRedirect()->assertSessionHas('swal', fn ($swal) => $swal['text'] === 'The import VAT must be a number of 0 or more.');
        $this->assertFalse(DB::table('tbl_bill')->where('id', $billId)->exists());
    }

    public function test_the_panel_forms_take_a_16th_digit_and_say_why(): void
    {
        $settings = Livewire::test(GeneralSettings::class)
            ->fillForm(['trn' => self::SIXTEEN])
            ->call('save')
            ->assertHasFormErrors(['trn']);
        $this->assertContains('The TRN must be exactly 15 digits.', $settings->errors()->get('data.trn'));
        $this->assertNotSame(self::SIXTEEN, DB::table('tbl_config')->where('id', 1)->value('trn'));

        $party = Livewire::test(CreateParty::class)
            ->assertDontSeeHtml('maxlength="15"')
            ->fillForm([
                'party_name' => 'Long TRN Panel', 'type' => PartyType::BUSINESS, 'contact_number' => '+97150'.random_int(1000000, 9999999),
                'currency' => 1, 'branches' => [(string) $this->branch], 'country' => 'AE', 'emirate' => 'DXB',
                'vat_registered' => true, 'trn' => self::SIXTEEN,
            ])
            ->call('create')
            ->assertHasFormErrors(['trn']);
        $this->assertContains('The TRN must be exactly 15 digits.', $party->errors()->get('data.trn'));
        $this->assertFalse(DB::table('tbl_party')->where('party_name', 'Long TRN Panel')->exists());

        // a foreign tax number: digits, at most 15
        $foreign = Livewire::test(CreateParty::class)
            ->fillForm(['party_name' => 'Long Tax Number', 'type' => PartyType::BUSINESS, 'contact_number' => '+96650'.random_int(1000000, 9999999),
                'currency' => 1, 'branches' => [(string) $this->branch], 'country' => 'SA', 'trn' => self::SIXTEEN])
            ->call('create')
            ->assertHasFormErrors(['trn']);
        $this->assertContains('The tax number may only contain digits (at most 15).', $foreign->errors()->get('data.trn'));

        $bill = Livewire::test(CreateBill::class)
            ->fillForm(['customs_declaration_no' => str_repeat('9', 21), 'import_vat_paid' => -1])
            ->call('create')
            ->assertHasFormErrors(['customs_declaration_no', 'import_vat_paid']);
        $this->assertContains('The customs declaration number may be at most 20 characters.', $bill->errors()->get('data.customs_declaration_no'));
        $this->assertContains('The import VAT must be a number of 0 or more.', $bill->errors()->get('data.import_vat_paid'));
    }
}
