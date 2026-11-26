<?php

namespace Tests\Feature;

use App\Filament\Pages\GeneralSettings;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\Emirates;
use App\Support\SoftwareIdentity;
use App\Support\TaxProfile;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * FTA plan F1 (software identity) and F2 (company and branch tax profile): Settings > General saves
 * the Arabic name, address, emirate, TRN and tax agent in both UIs with the same rules, the VAT rate
 * cannot be changed through the form, and each branch has the emirate of its supplies.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaTaxProfileTest.php
 */
class FtaTaxProfileTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        // a closing date set while trying the app out locally must not close this test's dates (rolled back)
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->admin = User::where('role', 1)->firstOrFail();
        app(SiteConfig::class)->refresh();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_the_software_identity_reads_the_version_file(): void
    {
        $version = trim((string) file_get_contents(base_path('VERSION')));

        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $version);
        $this->assertSame($version, SoftwareIdentity::version());
        $this->assertSame('Easy Jewelry '.$version, SoftwareIdentity::productVersion());
        $this->assertSame('FAFv1.0.0', SoftwareIdentity::fafVersion());
    }

    public function test_a_trn_is_blank_or_exactly_15_digits(): void
    {
        $this->assertNull(TaxProfile::trnError(''));
        $this->assertNull(TaxProfile::trnError('100123456700003'));
        $this->assertNotNull(TaxProfile::trnError('10012345670000'));   // 14 digits
        $this->assertNotNull(TaxProfile::trnError('1001234567000031')); // 16 digits
        $this->assertNotNull(TaxProfile::trnError('10012345670000A'));
    }

    public function test_the_filament_page_saves_the_tax_profile_and_keeps_the_vat_rate(): void
    {
        $vatRate = (float) DB::table('tbl_config')->where('id', 1)->value('vat_rate');

        Livewire::actingAs($this->admin)
            ->test(GeneralSettings::class)
            ->fillForm([
                'company_name' => 'Gold Souk Jewellers LLC',
                'company_name_ar' => 'مجوهرات سوق الذهب ذ.م.م',
                'company_address' => 'Shop 12, Gold Souk, Deira',
                'emirate' => 'DXB',
                'trn' => '100123456700003',
                'tax_agency_name' => 'Tax Partners',
                'tan' => '20000123',
                'tax_agent_name' => 'A. Agent',
                'taan' => '30000456',
                'vat_rate' => 12,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $row = DB::table('tbl_config')->where('id', 1)->first();
        $this->assertSame('Gold Souk Jewellers LLC', $row->company_name);
        $this->assertSame('مجوهرات سوق الذهب ذ.م.م', $row->company_name_ar);
        $this->assertSame('Shop 12, Gold Souk, Deira', $row->company_address);
        $this->assertSame('DXB', $row->emirate);
        $this->assertSame('100123456700003', $row->trn);
        $this->assertSame(['Tax Partners', '20000123', 'A. Agent', '30000456'], [$row->tax_agency_name, $row->tan, $row->tax_agent_name, $row->taan]);
        $this->assertEqualsWithDelta($vatRate, (float) $row->vat_rate, 0.0001, 'the VAT rate is not taken from the form');
    }

    public function test_the_filament_page_refuses_a_bad_trn(): void
    {
        $before = DB::table('tbl_config')->where('id', 1)->value('trn');

        Livewire::actingAs($this->admin)
            ->test(GeneralSettings::class)
            ->fillForm(['trn' => '12345'])
            ->call('save')
            ->assertHasFormErrors(['trn']);

        $this->assertSame($before, DB::table('tbl_config')->where('id', 1)->value('trn'));
    }

    public function test_the_classic_page_saves_the_tax_profile_and_refuses_a_bad_trn(): void
    {
        $vatRate = (float) DB::table('tbl_config')->where('id', 1)->value('vat_rate');
        $form = [
            'save' => 1,
            'company_name' => 'Gold Souk Jewellers LLC',
            'company_name_ar' => 'مجوهرات سوق الذهب',
            'company_address' => 'Deira, Dubai',
            'emirate' => 'SHJ',
            'website' => 'example.com',
            'trn' => '100123456700003',
            'tax_agency_name' => '',
            'tan' => '',
            'tax_agent_name' => 'A. Agent',
            'taan' => '30000456',
            'cookie_lifetime' => 24,
            'exchange_rate_accuracy' => 4,
            'weight_accuracy' => 3,
            'amount_accuracy' => 2,
            'vat_rate' => 12,
            'print_language' => 'en',
            'country' => 'AE',
        ];

        $this->actingAs($this->admin)->get('/generalset')->assertOk()
            ->assertSee('name="company_name_ar"', false)
            ->assertSee('name="emirate"', false)
            ->assertSee('name="taan"', false);

        $this->actingAs($this->admin)->post('/generalset', $form)->assertRedirect('/generalset');

        $row = DB::table('tbl_config')->where('id', 1)->first();
        $this->assertSame(['مجوهرات سوق الذهب', 'Deira, Dubai', 'SHJ', '100123456700003', 'A. Agent', '30000456'],
            [$row->company_name_ar, $row->company_address, $row->emirate, $row->trn, $row->tax_agent_name, $row->taan]);
        $this->assertEqualsWithDelta($vatRate, (float) $row->vat_rate, 0.0001);

        // a bad TRN or emirate refuses the whole save
        $this->actingAs($this->admin)->post('/generalset', ['trn' => '12345', 'company_name' => 'Changed'] + $form);
        $this->actingAs($this->admin)->post('/generalset', ['emirate' => 'XXX', 'company_name' => 'Changed'] + $form);
        $this->assertSame('Gold Souk Jewellers LLC', DB::table('tbl_config')->where('id', 1)->value('company_name'));
        $this->assertSame('100123456700003', DB::table('tbl_config')->where('id', 1)->value('trn'));
    }

    public function test_a_branch_has_the_emirate_of_its_supplies_in_both_uis(): void
    {
        $branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_config')->where('id', 1)->update(['emirate' => 'AUH']);
        DB::table('tbl_branch')->where('id', $branch)->update(['emirate' => '']);
        app(SiteConfig::class)->refresh();

        // no own emirate: the company's
        $this->assertSame('AUH', Emirates::forBranch($branch));

        // Filament edit
        Livewire::actingAs($this->admin)
            ->test(EditBranch::class, ['record' => $branch])
            ->fillForm(['emirate' => 'RAK'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('RAK', DB::table('tbl_branch')->where('id', $branch)->value('emirate'));
        $this->assertSame('RAK', Emirates::forBranch($branch));
        $this->assertSame('1f', Emirates::RETURN_BOX[Emirates::forBranch($branch)]);

        // Classic edit modal; an unknown code is stored as none
        $row = DB::table('tbl_branch')->where('id', $branch)->first();
        $post = [
            'editbranchid' => $branch,
            'nameeditbranch' => $row->name,
            'emaileditbranch' => $row->email,
            'landlinenumbereditbranch' => $row->landline_number,
            'mobilenumbereditbranch' => $row->mobile_number,
            'addresseditbranch' => $row->address,
            'closingdateeditbranch' => '',
            // metal types (demo branch): a branch trades at least one metal
            'metaltypeseditbranch' => DB::table('tbl_branch_metal_type')->where('branch_id', $branch)->pluck('metal_type_id')->all() ?: [1],
        ];
        $this->actingAs($this->admin)->post('/modals/modaleditbranch', $post + ['emirateeditbranch' => 'FUJ']);
        $this->assertSame('FUJ', DB::table('tbl_branch')->where('id', $branch)->value('emirate'));

        $this->actingAs($this->admin)->post('/modals/modaleditbranch', $post + ['emirateeditbranch' => 'XXX']);
        $this->assertSame('', DB::table('tbl_branch')->where('id', $branch)->value('emirate'));
        $this->assertSame('AUH', Emirates::forBranch($branch));
    }
}
