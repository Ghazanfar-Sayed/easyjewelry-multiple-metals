<?php

namespace Tests\Feature;

use App\Filament\Resources\Parties\Pages\EditParty;
use App\Models\Party;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The edit party form must offer every field the add form does.
 *
 * The legacy add modal collects a KYC block (place of birth, birthday, passport / ID, nationality,
 * residential status, address, source of fund, political connection, employment status and details)
 * and invoice.php prints it, but modaleditparty.php never had those inputs — so a wrong passport
 * number or birthday could not be corrected once the party was saved. Both UIs now edit them.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PartyKycFieldsTest.php
 */
class PartyKycFieldsTest extends TestCase
{
    /** tbl_party column => the add modal's input id, which the edit modal must match. */
    private const KYC = [
        'placeofbirth' => 'placeofbirthaddparty',
        'birthday' => 'birthdayaddparty',
        'pid' => 'pidaddparty',
        'nationality' => 'nationalityaddparty',
        'resedentialstatus' => 'resedentialstatusaddparty',
        'address' => 'addressaddparty',
        'sourceoffund' => 'sourceoffundaddparty',
        'politicalconnection' => 'politicalconnectionaddparty',
        // the add modal's id carries a typo (employmentstatu-s-h) that the column does not
        'employmentstatus' => 'employmentstatushaddparty',
        'employmentdetails' => 'employmentdetailsaddparty',
    ];

    private int $partyId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->partyId = (int) DB::table('tbl_party')->insertGetId([
            'party_name' => 'KYC Test Party',
            'type' => 1,
            'description' => '',
            'contact_number' => '+971500000'.random_int(100, 999),
            'email' => 'kyc@example.com',
            'trn' => '',
            'currency' => 1,
            'branch' => 1,
            'placeofbirth' => 'Old City',
            'birthday' => '1980-01-01',
            'pid' => 'OLD-PID',
            'nationality' => 'Old',
            'resedentialstatus' => 'Tourist',
            'address' => 'Old address',
            'sourceoffund' => 'Gift',
            'politicalconnection' => 'No',
            'employmentstatus' => 'Unemployed',
            'employmentdetails' => 'Old employer',
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    /** Every KYC input of the add modal has its counterpart on the edit modal. */
    public function test_the_edit_modal_has_every_field_the_add_modal_has(): void
    {
        // rendered, as the nationality comes from a partial shared by both modals (party-nationality-field)
        $add = $edit = $this->actingAs($this->admin())->get('/viewparties')->assertOk()->getContent();

        foreach (self::KYC as $column => $addId) {
            $this->assertStringContainsString('id="'.$addId.'"', $add, "the add modal lost {$column}");
            $this->assertStringContainsString('id="'.$column.'editparty"', $edit, "the edit modal has no {$column}");
            $this->assertStringContainsString('name="'.$column.'editparty"', $edit, "the edit modal does not post {$column}");
        }
    }

    /** The modal is filled from ajaxedit, which has to return the KYC columns. */
    public function test_ajaxedit_returns_the_kyc_columns_of_a_party(): void
    {
        $data = $this->actingAs($this->admin())
            ->get('/ajax/ajaxedit?type=5&id='.$this->partyId)
            ->assertOk()
            ->json();

        foreach (array_keys(self::KYC) as $column) {
            $this->assertArrayHasKey($column, $data);
        }

        $this->assertSame('OLD-PID', $data['pid']);
    }

    /** Saving the classic edit modal writes them (the whole point: they can be corrected). */
    public function test_the_classic_edit_modal_saves_the_kyc_columns(): void
    {
        $party = DB::table('tbl_party')->where('id', $this->partyId)->first();

        $this->actingAs($this->admin())
            ->post('/modals/modaleditparty', [
                'editpartyid' => $this->partyId,
                'partynameeditparty' => 'KYC Test Party',
                'typeeditparty' => $party->type,
                'descriptioneditparty' => '',
                'contact_numbereditparty' => $party->contact_number,
                'emaileditparty' => $party->email,
                'trneditparty' => '',
                'currencyeditparty' => $party->currency,
                'brancheditparty' => $party->branch,
                'placeofbirtheditparty' => 'New City',
                'birthdayeditparty' => '1990-12-31',
                'pideditparty' => 'NEW-PID',
                'nationalityeditparty' => 'India', // a country of the list (App\Support\Countries)
                'resedentialstatuseditparty' => 'UAE Resident',
                'addresseditparty' => 'New address',
                'sourceoffundeditparty' => 'Salary',
                'politicalconnectioneditparty' => 'Yes',
                'employmentstatuseditparty' => 'Employed',
                'employmentdetailseditparty' => 'New employer',
            ])
            ->assertRedirect();

        $saved = DB::table('tbl_party')->where('id', $this->partyId)->first();

        $this->assertSame('New City', $saved->placeofbirth);
        $this->assertSame('1990-12-31', (string) $saved->birthday);
        $this->assertSame('NEW-PID', $saved->pid);
        $this->assertSame('India', $saved->nationality);
        $this->assertSame('UAE Resident', $saved->resedentialstatus);
        $this->assertSame('New address', $saved->address);
        $this->assertSame('Salary', $saved->sourceoffund);
        $this->assertSame('Yes', $saved->politicalconnection);
        $this->assertSame('Employed', $saved->employmentstatus);
        $this->assertSame('New employer', $saved->employmentdetails);

        // the columns it always saved are untouched
        $this->assertSame('KYC Test Party', $saved->party_name);
        $this->assertSame((int) $party->branch, (int) $saved->branch);
    }

    /** The Filament edit page shows the same block and saves it. */
    public function test_the_filament_edit_page_shows_and_saves_the_kyc_block(): void
    {
        Livewire::actingAs($this->admin())
            ->test(EditParty::class, ['record' => $this->partyId])
            ->assertOk()
            ->assertFormFieldExists('pid')
            ->assertFormFieldExists('birthday')
            ->assertFormSet(['pid' => 'OLD-PID', 'nationality' => 'Old'])
            ->fillForm([
                'pid' => 'NEW-PID',
                'nationality' => 'India',
                'sourceoffund' => 'Salary',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $saved = Party::findOrFail($this->partyId);

        $this->assertSame('NEW-PID', $saved->pid);
        $this->assertSame('India', $saved->nationality);
        $this->assertSame('Salary', $saved->sourceoffund);
    }

    /**
     * A party added with no birthday carries 0000-00-00 (the column is NOT NULL), which the date
     * picker would otherwise show as 30/11/-001.
     */
    public function test_a_zero_birthday_opens_as_an_empty_date(): void
    {
        DB::table('tbl_party')->where('id', $this->partyId)->update(['birthday' => '0000-00-00']);

        Livewire::actingAs($this->admin())
            ->test(EditParty::class, ['record' => $this->partyId])
            ->assertOk()
            ->assertFormSet(['birthday' => null]);
    }

    private function admin(): User
    {
        return User::where('role', 1)->firstOrFail();
    }
}
