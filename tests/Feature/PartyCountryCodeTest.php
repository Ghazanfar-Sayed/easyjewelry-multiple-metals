<?php

namespace Tests\Feature;

use App\Filament\Resources\Parties\Pages\CreateParty;
use App\Filament\Resources\Parties\Pages\EditParty;
use App\Models\PartyType;
use App\Models\User;
use App\Support\Countries;
use App\Support\PhoneNumber;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The Add / Edit Party forms of both UIs: the nationality is a country of the list (App\Support\
 * Countries, the name stored), the contact number has a dialling-code picker (UAE +971 by default)
 * and is stored as "+971501234567" (App\Support\PhoneNumber). Parties saved before — a number
 * without a code, a nationality typed freely — still edit and save, and the duplicate check sees a
 * number with and without its code as the same one.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PartyCountryCodeTest.php
 */
class PartyCountryCodeTest extends TestCase
{
    use InsertsLegacyRows;

    private const UAE = 'United Arab Emirates';

    private User $admin;

    private int $branch;

    /** a random UAE mobile, the 9 digits after +971 */
    private string $mobile;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        $this->branch = $this->row('tbl_branch', ['name' => 'PCC Branch']);
        $this->mobile = '50'.random_int(1000000, 9999999);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function classicAdd(array $overrides = []): void
    {
        $this->post('/modals/modaladdparty', $overrides + [
            'partynameaddparty' => 'PCC Classic',
            'typeaddparty' => PartyType::RETAIL,
            'descriptionaddparty' => '',
            'contact_countryaddparty' => 'AE',
            'contact_numberaddparty' => '0'.$this->mobile,
            'emailaddparty' => '',
            'trnaddparty' => '',
            'currencyaddparty' => 1,
            'branchaddparty' => [$this->branch],
            'nationalityaddparty' => self::UAE,
        ])->assertRedirect();
    }

    private function parties(): array
    {
        return DB::table('tbl_party')->where('branch', $this->branch)->orderBy('id')->get()->all();
    }

    private function oldParty(array $values = []): int
    {
        return $this->row('tbl_party', $values + [
            'party_name' => 'PCC Old', 'type' => PartyType::RETAIL, 'currency' => 1, 'branch' => $this->branch,
            'contact_number' => '0'.$this->mobile, 'nationality' => 'Indian', 'birthday' => '0000-00-00',
        ]);
    }

    // ------------------------------------------------------------------ the lists

    public function test_the_lists_come_from_the_country_source(): void
    {
        // one dialling code per current country, every one of them a country of the list
        $this->assertSame([], array_diff_key(Countries::DIAL_CODES, Countries::LIST));
        $this->assertSame('971', Countries::dialCode('AE'));
        $this->assertSame('🇦🇪 +971 United Arab Emirates', Countries::dialOptions()['AE']);
        $this->assertSame(self::UAE, array_key_first(Countries::nationalityOptions()));
        // the retired codes (UK, SU …) are no second "United Kingdom" / "Russia"
        $this->assertCount(count(array_unique(Countries::nationalityOptions())), Countries::nationalityOptions());

        $this->assertSame(['AE', '501234567'], PhoneNumber::split('+971501234567'));
        $this->assertSame(['US', '2025550101'], PhoneNumber::split('+12025550101'));
        $this->assertSame(['GB', '7700900123'], PhoneNumber::split('00447700900123'));
        $this->assertSame([PhoneNumber::NO_CODE, '0501234567'], PhoneNumber::split('0501234567'));
        $this->assertSame([PhoneNumber::NO_CODE, '0000000000'], PhoneNumber::split('0000000000'));
    }

    public function test_the_number_is_checked_on_the_server(): void
    {
        $this->assertSame(['+971501234567', null], PhoneNumber::fromInput('AE', '050-123 4567'));
        $this->assertSame(['+919876543210', null], PhoneNumber::fromInput('IN', '98765 43210'));
        // typed with its code: the code wins over the picker
        $this->assertSame(['+447700900123', null], PhoneNumber::fromInput('AE', '+44 7700 900123'));

        $this->assertNotNull(PhoneNumber::fromInput('AE', '50123')[1], 'too short for the UAE');
        $this->assertNotNull(PhoneNumber::fromInput('AE', '5012345678901')[1], 'too long for the UAE');
        $this->assertNotNull(PhoneNumber::fromInput('AE', '50 abc 4567')[1], 'digits only');
        $this->assertNotNull(PhoneNumber::fromInput('XX', '501234567')[1], 'a code of the list');
        $this->assertNotNull(PhoneNumber::fromInput(PhoneNumber::NO_CODE, '0501234567')[1], 'a new party has a code');
        $this->assertNotNull(PhoneNumber::fromInput(PhoneNumber::NO_CODE, '0501234567', '+971501234567')[1], 'one with a code keeps one');

        $this->assertNull(Countries::nationalityFromInput('Martian'));
        $this->assertSame('India', Countries::nationalityFromInput('IN'));
        $this->assertSame('Indian', Countries::nationalityFromInput('Indian', 'Indian'), 'a value typed before the list stays');
    }

    // ------------------------------------------------------------------ Classic

    public function test_the_classic_add_modal_shows_the_pickers(): void
    {
        $this->get('/viewparties')->assertOk()
            ->assertSee('name="contact_countryaddparty"', false)
            ->assertSee('name="contact_countryeditparty"', false)
            ->assertSee('<option value="AE" data-data=', false)
            ->assertSee('name="nationalityaddparty"', false)
            ->assertSee('<option value="'.self::UAE.'" selected>', false)
            ->assertDontSee('intlTelInput(', false);
    }

    public function test_the_classic_add_saves_the_uae_default(): void
    {
        $this->classicAdd();

        [$party] = $this->parties();
        $this->assertSame('+971'.$this->mobile, $party->contact_number);
        $this->assertSame(self::UAE, $party->nationality);
    }

    public function test_the_classic_add_saves_another_country(): void
    {
        $this->classicAdd(['contact_countryaddparty' => 'IN', 'contact_numberaddparty' => '98765 43210', 'nationalityaddparty' => 'India']);

        [$party] = $this->parties();
        $this->assertSame('+919876543210', $party->contact_number);
        $this->assertSame('India', $party->nationality);
    }

    public function test_the_classic_add_refuses_a_bad_number_or_nationality(): void
    {
        $this->classicAdd(['contact_countryaddparty' => 'XX']);
        $this->classicAdd(['contact_numberaddparty' => '05012']);
        $this->classicAdd(['contact_numberaddparty' => '050 12A 4567']);
        $this->classicAdd(['nationalityaddparty' => 'Martian']);

        $this->assertSame([], $this->parties());
    }

    public function test_the_classic_duplicate_check_sees_the_number_with_and_without_its_code(): void
    {
        // saved before the codes: 050…; the same number typed with its code is a duplicate
        $this->oldParty();
        $this->classicAdd(['contact_numberaddparty' => $this->mobile]);
        $this->assertCount(1, $this->parties());

        // saved with its code: typed again with the trunk 0 is a duplicate too
        DB::table('tbl_party')->where('branch', $this->branch)->update(['contact_number' => '+971'.$this->mobile]);
        $this->classicAdd(['contact_numberaddparty' => '0'.$this->mobile]);
        $this->assertCount(1, $this->parties());

        // another currency is another party (the legacy unique key)
        $usd = $this->row('tbl_currency', ['currency_abbreviation' => 'PCU', 'exchange_rate' => 3.67]);
        $this->classicAdd(['currencyaddparty' => $usd]);
        $this->assertCount(2, $this->parties());
    }

    public function test_the_classic_edit_splits_the_code_and_saves_it(): void
    {
        $id = $this->oldParty(['contact_number' => '+971'.$this->mobile, 'nationality' => self::UAE]);

        $data = $this->get('/ajax/ajaxedit?type=5&id='.$id)->assertOk()->json();
        $this->assertSame(['AE', $this->mobile], [$data['contact_country'], $data['contact_local']]);

        $this->post('/modals/modaleditparty', $this->classicEdit($id, ['contact_countryeditparty' => 'OM', 'contact_numbereditparty' => '9123 4567', 'nationalityeditparty' => 'Oman']))
            ->assertRedirect();

        $party = DB::table('tbl_party')->where('id', $id)->first();
        $this->assertSame(['+96891234567', 'Oman'], [$party->contact_number, $party->nationality]);
    }

    public function test_an_old_party_without_a_code_still_edits_and_saves_in_the_classic_modal(): void
    {
        $id = $this->oldParty();

        $data = $this->get('/ajax/ajaxedit?type=5&id='.$id)->assertOk()->json();
        $this->assertSame([PhoneNumber::NO_CODE, '0'.$this->mobile], [$data['contact_country'], $data['contact_local']]);

        // "No code" + the number as saved + the nationality typed before the list: all kept
        $this->post('/modals/modaleditparty', $this->classicEdit($id, ['partynameeditparty' => 'PCC Renamed']))->assertRedirect();

        $party = DB::table('tbl_party')->where('id', $id)->first();
        $this->assertSame(['PCC Renamed', '0'.$this->mobile, 'Indian'], [$party->party_name, $party->contact_number, $party->nationality]);

        // choosing the code then adds it
        $this->post('/modals/modaleditparty', $this->classicEdit($id, ['contact_countryeditparty' => 'AE']))->assertRedirect();
        $this->assertSame('+971'.$this->mobile, DB::table('tbl_party')->where('id', $id)->value('contact_number'));
    }

    public function test_the_classic_edit_refuses_a_duplicate(): void
    {
        $this->oldParty(['party_name' => 'PCC First']);
        $second = $this->oldParty(['party_name' => 'PCC Second', 'contact_number' => '+971509999999']);

        $this->post('/modals/modaleditparty', $this->classicEdit($second, ['contact_countryeditparty' => 'AE', 'contact_numbereditparty' => $this->mobile]));

        $this->assertSame('+971509999999', DB::table('tbl_party')->where('id', $second)->value('contact_number'));
    }

    private function classicEdit(int $id, array $overrides): array
    {
        $party = DB::table('tbl_party')->where('id', $id)->first();
        [$country, $local] = PhoneNumber::split($party->contact_number);

        return $overrides + [
            'editpartyid' => $id,
            'partynameeditparty' => $party->party_name,
            'typeeditparty' => $party->type,
            'descriptioneditparty' => '',
            'contact_countryeditparty' => $country,
            'contact_numbereditparty' => $local,
            'emaileditparty' => '',
            'trneditparty' => '',
            'currencyeditparty' => $party->currency,
            'brancheditparty' => $party->branch,
            'nationalityeditparty' => $party->nationality,
        ];
    }

    // ------------------------------------------------------------------ Filament

    private function filamentCreate(array $data)
    {
        return Livewire::test(CreateParty::class)
            ->assertFormSet(['contact_country' => 'AE', 'nationality' => self::UAE])
            ->fillForm($data + [
                'party_name' => 'PCC Filament',
                'type' => PartyType::RETAIL,
                'contact_number' => '0'.$this->mobile,
                'currency' => 1,
                'branches' => [(string) $this->branch],
            ])
            ->call('create');
    }

    public function test_the_filament_create_saves_the_uae_default(): void
    {
        $this->filamentCreate([])->assertHasNoFormErrors();

        [$party] = $this->parties();
        $this->assertSame(['+971'.$this->mobile, self::UAE], [$party->contact_number, $party->nationality]);
    }

    public function test_the_filament_create_saves_another_country(): void
    {
        $this->filamentCreate(['contact_country' => 'GB', 'contact_number' => '07700 900123', 'nationality' => 'United Kingdom'])
            ->assertHasNoFormErrors();

        [$party] = $this->parties();
        $this->assertSame(['+447700900123', 'United Kingdom'], [$party->contact_number, $party->nationality]);
    }

    public function test_the_filament_create_refuses_a_bad_number_nationality_or_duplicate(): void
    {
        $this->filamentCreate(['contact_number' => '50 12'])->assertHasFormErrors(['contact_number']);
        $this->filamentCreate(['nationality' => 'Martian'])->assertHasFormErrors(['nationality']);
        $this->assertSame([], $this->parties());

        // the same number saved before without its code
        $this->oldParty();
        $this->filamentCreate(['contact_number' => $this->mobile])->assertHasFormErrors(['contact_number' => 'Duplicate Party']);
        $this->assertCount(1, $this->parties());
    }

    public function test_the_filament_edit_splits_the_code_and_saves_it(): void
    {
        $id = $this->oldParty(['contact_number' => '+12025550101', 'nationality' => 'United States']);

        Livewire::test(EditParty::class, ['record' => $id])
            ->assertFormSet(['contact_country' => 'US', 'contact_number' => '2025550101', 'nationality' => 'United States'])
            ->fillForm(['contact_country' => 'AE', 'contact_number' => $this->mobile, 'nationality' => 'Pakistan'])
            ->call('save')
            ->assertHasNoFormErrors();

        $party = DB::table('tbl_party')->where('id', $id)->first();
        $this->assertSame(['+971'.$this->mobile, 'Pakistan'], [$party->contact_number, $party->nationality]);
    }

    public function test_an_old_party_without_a_code_still_edits_and_saves_in_filament(): void
    {
        $id = $this->oldParty();

        Livewire::test(EditParty::class, ['record' => $id])
            ->assertFormSet(['contact_number' => '0'.$this->mobile, 'nationality' => 'Indian'])
            ->assertFormFieldExists('contact_country', fn ($field) => blank($field->getState()) && ! $field->isRequired())
            ->fillForm(['party_name' => 'PCC Renamed'])
            ->call('save')
            ->assertHasNoFormErrors();

        $party = DB::table('tbl_party')->where('id', $id)->first();
        $this->assertSame(['PCC Renamed', '0'.$this->mobile, 'Indian'], [$party->party_name, $party->contact_number, $party->nationality]);
    }
}
