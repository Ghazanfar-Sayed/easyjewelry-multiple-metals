<?php

namespace Tests\Feature;

use App\Filament\Resources\Parties\Pages\CreateParty;
use App\Filament\Resources\Parties\Pages\EditParty;
use App\Models\PartyType;
use App\Models\User;
use App\Support\PartyTax;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * FTA plan F3: a party's tax profile — country and emirate, VAT registered + 15-digit TRN, the
 * reverse-charge declaration (CD 127/2024) and the self-billing agreement — saved with the same
 * rules (App\Support\PartyTax) by the Filament party pages and the classic add / edit modals.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaPartyTaxTest.php
 */
class FtaPartyTaxTest extends TestCase
{
    private const TRN = '100123456700003';

    private User $admin;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_the_rules(): void
    {
        $ok = fn (array $input, bool $noTrn = false) => PartyTax::fromInput($input, $noTrn)[1] === null;

        // a UAE TRN is 15 digits; a VAT registered party needs one
        $this->assertTrue($ok(['trn' => self::TRN, 'vat_registered' => 1]));
        $this->assertFalse($ok(['trn' => '12345']));
        $this->assertFalse($ok(['vat_registered' => 1]));
        // abroad: the foreign tax number, digits only
        $this->assertTrue($ok(['country' => 'SA', 'trn' => '3000123456', 'vat_registered' => 1]));
        $this->assertFalse($ok(['country' => 'SA', 'trn' => 'ABC']));
        // a retail ("No TRN") party is never registered and keeps no TRN
        [$values] = PartyTax::fromInput(['trn' => self::TRN, 'vat_registered' => 1], true);
        $this->assertSame(['', 0], [$values['trn'], $values['vat_registered']]);
        // an emirate only in the UAE; an unknown country is the UAE
        $this->assertSame('', PartyTax::fromInput(['country' => 'IN', 'emirate' => 'DXB'])[0]['emirate']);
        $this->assertSame('AE', PartyTax::fromInput(['country' => 'ZZ'])[0]['country']);

        // the reverse-charge declaration: registered UAE party, signed date first
        $this->assertTrue($ok(['trn' => self::TRN, 'vat_registered' => 1, 'rc_declaration_date' => '2026-01-01', 'rc_declaration_expiry' => '2026-12-31']));
        $this->assertFalse($ok(['trn' => self::TRN, 'rc_declaration_date' => '2026-01-01']));                        // not registered
        $this->assertFalse($ok(['trn' => self::TRN, 'vat_registered' => 1, 'rc_declaration_ref' => 'D-1']));          // no date
        $this->assertFalse($ok(['trn' => self::TRN, 'vat_registered' => 1, 'rc_declaration_date' => '2026-06-01', 'rc_declaration_expiry' => '2026-01-01']));
        // the self-billing agreement: reference and start date
        $this->assertTrue($ok(['self_billing_ref' => 'SB-1', 'self_billing_from' => '01/01/2026']));
        $this->assertFalse($ok(['self_billing_from' => '2026-01-01']));
        $this->assertFalse($ok(['self_billing_ref' => 'SB-1', 'self_billing_from' => '2026-06-01', 'self_billing_to' => '2026-01-01']));
        $this->assertFalse($ok(['self_billing_ref' => 'SB-1', 'self_billing_from' => '31/02/2026']));
    }

    public function test_a_declaration_and_an_agreement_cover_their_dates(): void
    {
        $party = ['trn' => self::TRN, 'vat_registered' => 1, 'country' => 'AE', 'rc_declaration_date' => '2026-02-01', 'rc_declaration_expiry' => '2026-12-31',
            'self_billing_ref' => 'SB-1', 'self_billing_from' => '2026-03-01', 'self_billing_to' => null];

        $this->assertFalse(PartyTax::hasRcDeclaration($party, '2026-01-31'));
        $this->assertTrue(PartyTax::hasRcDeclaration($party, '2026-02-01'));
        $this->assertTrue(PartyTax::hasRcDeclaration($party, '2026-12-31'));
        $this->assertFalse(PartyTax::hasRcDeclaration($party, '2027-01-01'));
        $this->assertFalse(PartyTax::hasRcDeclaration(['vat_registered' => 0] + $party, '2026-06-01'));

        $this->assertFalse(PartyTax::hasSelfBilling($party, '2026-02-28'));
        $this->assertTrue(PartyTax::hasSelfBilling($party, '2030-01-01'));
    }

    public function test_the_filament_pages_save_the_tax_profile(): void
    {
        $contact = '+97150'.random_int(1000000, 9999999);

        Livewire::actingAs($this->admin)
            ->test(CreateParty::class)
            ->fillForm([
                'party_name' => 'Dealer LLC',
                'type' => PartyType::BUSINESS,
                'contact_number' => $contact,
                'currency' => 1,
                'branches' => [(string) $this->branch],
                'country' => 'AE',
                'emirate' => 'DXB',
                'vat_registered' => true,
                'trn' => self::TRN,
                'rc_declaration_date' => '2026-01-15',
                'rc_declaration_ref' => 'DECL-7',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $party = DB::table('tbl_party')->where('contact_number', $contact)->where('branch', $this->branch)->first();
        $this->assertNotNull($party);
        $this->assertSame(['AE', 'DXB', 1, self::TRN, '2026-01-15', null, 'DECL-7'],
            [$party->country, $party->emirate, (int) $party->vat_registered, $party->trn, $party->rc_declaration_date, $party->rc_declaration_expiry, $party->rc_declaration_ref]);

        // edit: a 14-digit TRN is refused
        Livewire::actingAs($this->admin)
            ->test(EditParty::class, ['record' => $party->id])
            ->fillForm(['trn' => '10012345670000'])
            ->call('save')
            ->assertHasFormErrors(['trn']);

        // edit: an export customer in Saudi Arabia, no longer under the declaration
        Livewire::actingAs($this->admin)
            ->test(EditParty::class, ['record' => $party->id])
            ->assertFormSet(['country' => 'AE', 'vat_registered' => true, 'rc_declaration_ref' => 'DECL-7'])
            ->fillForm(['country' => 'SA', 'trn' => '300012345600003', 'self_billing' => true, 'self_billing_ref' => 'SB-9', 'self_billing_from' => '2026-03-01'])
            ->call('save')
            ->assertHasNoFormErrors();

        $party = DB::table('tbl_party')->where('id', $party->id)->first();
        $this->assertSame(['SA', '', null, '', 'SB-9', '2026-03-01'],
            [$party->country, $party->emirate, $party->rc_declaration_date, $party->rc_declaration_ref, $party->self_billing_ref, $party->self_billing_from]);
    }

    public function test_the_classic_modals_save_the_tax_profile(): void
    {
        $contact = '+97150'.random_int(1000000, 9999999);
        $add = [
            'partynameaddparty' => 'Classic Dealer',
            'typeaddparty' => PartyType::BUSINESS,
            'descriptionaddparty' => '',
            'contact_numberaddparty' => $contact,
            'emailaddparty' => '',
            'trnaddparty' => self::TRN,
            'currencyaddparty' => 1,
            'branchaddparty' => [$this->branch],
            'countryaddparty' => 'AE',
            'emirateaddparty' => 'SHJ',
            'vatregisteredaddparty' => '1',
            'rcdeclarationdateaddparty' => '2026-01-01',
            'rcdeclarationexpiryaddparty' => '',
            'rcdeclarationrefaddparty' => 'D-1',
            'selfbillingrefaddparty' => '',
            'selfbillingfromaddparty' => '',
            'selfbillingtoaddparty' => '',
        ];

        $this->actingAs($this->admin)->get('/viewparties')->assertOk()
            ->assertSee('name="countryaddparty"', false)
            ->assertSee('name="vatregisterededitparty"', false);

        // a VAT registered party without a TRN is refused
        $this->actingAs($this->admin)->post('/modals/modaladdparty', ['trnaddparty' => ''] + $add);
        $this->assertFalse(DB::table('tbl_party')->where('contact_number', $contact)->exists());

        $this->actingAs($this->admin)->post('/modals/modaladdparty', $add)->assertRedirect();
        $party = DB::table('tbl_party')->where('contact_number', $contact)->where('branch', $this->branch)->first();
        $this->assertNotNull($party);
        $this->assertSame(['AE', 'SHJ', 1, '2026-01-01', 'D-1'], [$party->country, $party->emirate, (int) $party->vat_registered, $party->rc_declaration_date, $party->rc_declaration_ref]);

        // ajaxedit fills the edit modal with the tax columns
        $data = $this->actingAs($this->admin)->get('/ajax/ajaxedit?type=5&id='.$party->id)->assertOk()->json();
        $this->assertSame('SHJ', $data['emirate']);

        // edit: no longer registered, so the declaration has to go
        $edit = [
            'editpartyid' => $party->id,
            'partynameeditparty' => 'Classic Dealer',
            'typeeditparty' => PartyType::BUSINESS,
            'descriptioneditparty' => '',
            'contact_numbereditparty' => $contact,
            'emaileditparty' => '',
            'trneditparty' => self::TRN,
            'currencyeditparty' => 1,
            'brancheditparty' => $this->branch,
            'countryeditparty' => 'AE',
            'emirateeditparty' => 'SHJ',
            'vatregisterededitparty' => '0',
            'rcdeclarationdateeditparty' => '2026-01-01',
            'rcdeclarationrefeditparty' => 'D-1',
        ];
        $this->actingAs($this->admin)->post('/modals/modaleditparty', $edit);
        $this->assertSame(1, (int) DB::table('tbl_party')->where('id', $party->id)->value('vat_registered'), 'refused: a declaration needs a registered party');

        $this->actingAs($this->admin)->post('/modals/modaleditparty', ['rcdeclarationdateeditparty' => '', 'rcdeclarationrefeditparty' => ''] + $edit)->assertRedirect();
        $saved = DB::table('tbl_party')->where('id', $party->id)->first();
        $this->assertSame([0, null, ''], [(int) $saved->vat_registered, $saved->rc_declaration_date, $saved->rc_declaration_ref]);
    }
}
