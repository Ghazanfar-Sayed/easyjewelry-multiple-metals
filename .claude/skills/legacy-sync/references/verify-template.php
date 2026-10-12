<?php

/*
 * Scratch verification test for a legacy sync — copy to the session scratchpad (NOT tests/),
 * replace the example checks, run with:
 *
 *   SYNC_LOG="<scratch>/sync.log" vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php <scratch>/LegacySyncCheckTest.php
 *   cat "<scratch>/sync.log"
 *
 * Why it looks like this (see the project memory note "Livewire tests against MySQL"):
 *  - phpunit.xml forces sqlite, which cannot load the legacy schema → --no-configuration keeps .env (MySQL ej_laravel);
 *  - APP_ENV=testing BEFORE bootstrapping: CSRF is skipped and Filament's fillForm()/callAction() work;
 *  - PHPUnit output is a JSON summary (laravel/pao), echo is lost → PASS/FAIL lines go to a log file;
 *  - everything runs in a transaction that is rolled back — but FILES are not: back up and restore
 *    anything a POST deletes or overwrites (logos, favicon, attachments).
 */

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\TestCase;

class LegacySyncCheckTest extends TestCase
{
    use \Illuminate\Foundation\Testing\Concerns\InteractsWithAuthentication;
    use \Illuminate\Foundation\Testing\Concerns\InteractsWithSession;
    use \Illuminate\Foundation\Testing\Concerns\MakesHttpRequests;

    protected $app;

    private static string $log;

    private function check(bool $ok, string $what): void
    {
        file_put_contents(self::$log, ($ok ? 'PASS ' : 'FAIL ').$what.PHP_EOL, FILE_APPEND);
        $this->assertTrue($ok, $what);
    }

    protected function setUp(): void
    {
        putenv('APP_ENV=testing');
        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
        $this->app = require getcwd().'/bootstrap/app.php';
        $this->app->make(Kernel::class)->bootstrap();
        self::$log = getenv('SYNC_LOG') ?: sys_get_temp_dir().'/legacy-sync-check.log';
        DB::beginTransaction();
        $this->actingAs(User::query()->where('useremail', 'superadmin@example.com')->firstOrFail());
    }

    protected function tearDown(): void
    {
        DB::rollBack();
    }

    public function test_classic(): void
    {
        // A page with data (the smoke test calls pages without ?id= / ?branch=).
        $html = $this->get('/branch?branch=1')->assertOk()->getContent();
        $this->check(str_contains($html, '<th>Total Making</th>'), 'branch: Total Making column');

        // Data the page needs can be inserted here — it is rolled back.
        DB::table('tbl_reminder')->insert(['date' => now()->toDateString(), 'memo' => 'x', 'creator' => 1, 'created_at' => now()]);

        // A POST that deletes a file: back it up, restore in finally.
        $fav = public_path('favicon.ico');
        $backup = file_get_contents($fav);
        try {
            $this->post('/generalset', ['remove_favicon' => 1])->assertRedirect('/generalset');
            $this->check(! is_file($fav), 'generalset: remove_favicon');
        } finally {
            file_put_contents($fav, $backup);
        }

        // Tip: global modals (partials/global-modals) are rendered on every classic page and may contain
        // the same legacy snippet you are checking for — assert on a string unique to the page.
    }

    public function test_filament(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get('/admin/branch-stock?branch=1')->assertOk();

        // Header action that opens a modal: modal content is not in assertSee() output.
        Livewire::withQueryParams(['branch' => 1])->test(\App\Filament\Pages\BranchStock::class)
            ->mountAction('purityAccuracy')
            ->assertMountedActionModalSee('Calculated Purity');

        // Action inside a form schema: give its Actions component a ->key('...') to address it.
        // Livewire::test(\App\Filament\Pages\GeneralSettings::class)
        //     ->callAction(\Filament\Actions\Testing\TestAction::make('removeLogo')->schemaComponent('removeLogo-actions', 'form'));

        // Table filter.
        Livewire::test(\App\Filament\Resources\Bills\Pages\ListBills::class)
            ->filterTable('numeric', ['column' => 'total', 'op' => 'eq', 'value' => '-987654'])
            ->assertCountTableRecords(0);

        $this->check(true, 'filament checks');
    }
}
