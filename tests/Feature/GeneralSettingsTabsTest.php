<?php

namespace Tests\Feature;

use App\Filament\Pages\GeneralSettings;
use App\Http\Controllers\Pages\GeneralsetController;
use App\Models\User;
use App\Services\SiteConfig;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Settings > General in tabs (Company, Tax, Branding & Printing, Accounting, Security, AI Assistant),
 * the same in both UIs: one Save keeps every tab (the classic AI Assistant tab included), an error
 * names its tab, and a Remove button no longer throws away unsaved edits.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/GeneralSettingsTabsTest.php
 */
class GeneralSettingsTabsTest extends TestCase
{
    private User $admin;

    /** a logo file made for the Remove test (deleted again in tearDown) */
    private ?string $logoFile = null;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        // a closing date set while trying the app out locally must not refuse this test's saves (rolled back)
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null, 'closing_password' => null]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->admin = User::where('role', 1)->firstOrFail();
        app(SiteConfig::class)->refresh();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        if ($this->logoFile !== null && is_file($this->logoFile)) {
            @unlink($this->logoFile);
        }

        parent::tearDown();
    }

    /** The fields the classic page always posts. */
    private function classicForm(array $overrides = []): array
    {
        return $overrides + [
            'save' => 'save',
            'company_name' => 'Tabbed Jewellers LLC',
            'website' => 'example.com',
            'trn' => '',
            'emirate' => 'DXB',
            'cookie_lifetime' => 24,
            'exchange_rate_accuracy' => 4,
            'weight_accuracy' => 3,
            'amount_accuracy' => 2,
            'print_language' => 'en',
            'country' => 'AE',
        ];
    }

    public function test_the_tabs_are_the_same_in_both_uis(): void
    {
        $page = $this->actingAs($this->admin)->get('/generalset')->assertOk();
        foreach (GeneralsetController::TABS as $key => $label) {
            $page->assertSee('href="#gs-'.$key.'"', false)->assertSee(e($label), false);
        }
        // the AI Assistant tab is inside the one form, and the Remove buttons skip the browser checks
        $page->assertSee('name="ai_settings_form"', false)
            ->assertDontSee('Save AI settings')
            ->assertSee('name="remove_logo" value="1" formnovalidate', false);

        $this->assertSame('ai', GeneralsetController::tabOf('ai_commands.0.name'));
        $this->assertSame('security', GeneralsetController::tabOf('password_history'));
        $this->assertSame('tax', GeneralsetController::tabOf('ct_trn'));
        $this->assertSame('accounting', GeneralsetController::tabOf('closing_password_current'));

        $filament = Livewire::actingAs($this->admin)->test(GeneralSettings::class)->assertOk();
        foreach (GeneralsetController::TABS as $label) {
            $filament->assertSee($label);
        }
        // the ounce rate is the stored grams per troy ounce in both UIs (the legacy showed it so)
        $filament->assertFormSet(['grams_per_ounce_rate' => cfg('grams_per_ounce')]);
        $page->assertSee('name="grams_per_ounce_rate" value="'.cfg('grams_per_ounce').'"', false);

        // ?tab=tax opens the Tax tab (the same word as the classic #tax)
        request()->query->set('tab', 'tax');
        $this->assertSame(2, $filament->instance()->form->getComponent('settings-tabs')->getActiveTab());
        request()->query->remove('tab');
    }

    public function test_one_classic_save_keeps_the_fields_of_every_tab_including_the_ai_assistant(): void
    {
        $this->actingAs($this->admin)->post('/generalset', $this->classicForm([
            'active_tab' => 'security',
            'company_name' => 'Tabbed Jewellers LLC',              // Company
            'ct_trn' => 'CT-12345',                                // Tax
            'country' => 'AF',                                     // Branding & Printing
            'weight_accuracy' => 2,                                // Accounting
            'password_min_length' => 12,                           // Security
            'ai_settings_form' => '1',                             // AI Assistant
            'ai_enabled' => '1',
            'ai_effort' => 'medium',
            'ai_monthly_budget' => '42.5',
            'ai_commands_form' => '1',
        ]))->assertRedirect('/generalset#security');

        $row = DB::table('tbl_config')->where('id', 1)->first();
        $this->assertSame('Tabbed Jewellers LLC', $row->company_name);
        $this->assertSame('CT-12345', $row->ct_trn);
        $this->assertSame('AF', $row->country);
        $this->assertSame(2, (int) $row->weight_accuracy);
        $this->assertSame(12, (int) $row->password_min_length);
        $this->assertSame('medium', $row->ai_effort);
        $this->assertSame(1, (int) $row->ai_enabled);
        $this->assertEqualsWithDelta(42.5, (float) $row->ai_monthly_budget, 0.001);

        // a form without the AI tab keeps the stored AI settings; the old /generalset/ai route still saves them
        $this->actingAs($this->admin)->post('/generalset', $this->classicForm())->assertRedirect('/generalset');
        $this->assertSame('medium', DB::table('tbl_config')->where('id', 1)->value('ai_effort'));
        $this->actingAs($this->admin)->post('/generalset/ai', ['ai_effort' => 'high', 'ai_enabled' => '1'])->assertRedirect('/generalset#ai');
        $this->assertSame('high', DB::table('tbl_config')->where('id', 1)->value('ai_effort'));
    }

    public function test_one_filament_save_keeps_the_fields_of_every_tab(): void
    {
        Livewire::actingAs($this->admin)
            ->test(GeneralSettings::class)
            ->fillForm([
                'company_name' => 'Tabbed Jewellers LLC',
                'ct_trn' => 'CT-67890',
                'country' => 'AF',
                'amount_accuracy' => 3,
                'login_max_attempts' => 7,
                'ai_effort' => 'high',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $row = DB::table('tbl_config')->where('id', 1)->first();
        $this->assertSame(['Tabbed Jewellers LLC', 'CT-67890', 'AF', 3, 7, 'high'],
            [$row->company_name, $row->ct_trn, $row->country, (int) $row->amount_accuracy, (int) $row->login_max_attempts, $row->ai_effort]);
    }

    public function test_an_error_on_the_tax_tab_is_reported_on_that_tab(): void
    {
        // Filament: the field has the error and the Tax tab is badged with it
        $page = Livewire::actingAs($this->admin)
            ->test(GeneralSettings::class)
            ->fillForm(['company_name' => 'Not Saved', 'trn' => '12345'])
            ->call('save')
            ->assertHasFormErrors(['trn']);
        $this->assertSame(1, $page->instance()->tabErrorCount('tax'));
        $this->assertSame(0, $page->instance()->tabErrorCount('company'));

        // a server-side check (the emirate) too, and it opens the tab in the browser
        Livewire::actingAs($this->admin)
            ->test(GeneralSettings::class)
            ->set('data.emirate', 'XXX')
            ->call('save')
            ->assertHasErrors(['data.emirate'])
            ->assertDispatched('form-validation-error');

        // Classic: back on #tax, the field named for the page to mark, what was typed kept
        $this->actingAs($this->admin)->post('/generalset', $this->classicForm(['company_name' => 'Not Saved', 'emirate' => 'XXX']))
            ->assertRedirect('/generalset#tax')
            ->assertSessionHas('generalset_error', 'emirate')
            ->assertSessionHasInput('company_name', 'Not Saved');
        $this->assertNotSame('Not Saved', DB::table('tbl_config')->where('id', 1)->value('company_name'));
    }

    public function test_removing_a_logo_in_filament_keeps_an_unsaved_company_name(): void
    {
        $id = 900000000 + random_int(1, 99999999);
        $dir = public_path('assets/logo');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $this->logoFile = $dir.DIRECTORY_SEPARATOR.$id.'.png';
        file_put_contents($this->logoFile, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        DB::table('tbl_config')->where('id', 1)->update(['logopicid' => $id]);
        app(SiteConfig::class)->refresh();

        Livewire::actingAs($this->admin)
            ->test(GeneralSettings::class)
            ->set('data.company_name', 'Typed But Not Saved')
            ->callAction(TestAction::make('removeLogo')->schemaComponent('settings-tabs.branding.removeLogo-actions', 'form'))
            ->assertHasNoErrors()
            ->assertSet('data.company_name', 'Typed But Not Saved');

        $this->assertSame(0, (int) DB::table('tbl_config')->where('id', 1)->value('logopicid'));
        $this->assertFileDoesNotExist($this->logoFile);
    }
}
