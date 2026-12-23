<?php

namespace Tests\Feature;

use App\Filament\Pages\BackupSettings;
use App\Mail\BackupMail;
use App\Models\User;
use App\Services\BackupService;
use App\Services\SiteConfig;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F20: backups (App\Services\BackupService) — encrypted, dated, checked, restorable, rotated —,
 * the year archive, the protected download, and no automatic deletion of branches.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaBackupTest.php
 */
class FtaBackupTest extends TestCase
{
    use InsertsLegacyRows;

    private const SPARE = 'ej_laravel_backup_verify_test';

    private BackupService $service;

    /** @var list<string> files made by the test */
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1]); // the Classic pages, whatever the local setting
        app(SiteConfig::class)->refresh();
        $this->service = app(BackupService::class);
        $this->actingAs(User::where('role', 1)->firstOrFail());
    }

    protected function tearDown(): void
    {
        foreach (DB::table('tbl_backup_file')->get() as $b) {
            $path = $this->service->path($b);
            if (in_array($b->file, $this->made, true) && is_file($path)) {
                @chmod($path, 0640);
                @unlink($path);
            }
        }
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        DB::connection('mysql')->statement('DROP DATABASE IF EXISTS `'.self::SPARE.'`');

        parent::tearDown();
    }

    private function backup(string $kind = 'manual'): object
    {
        $b = $this->service->create($kind, 1);
        $this->made[] = $b->file;

        return $b;
    }

    public function test_a_backup_is_encrypted_dated_and_counted(): void
    {
        $party = $this->row('tbl_party', ['party_name' => 'Backup Party', 'type' => 1, 'contact_number' => '0599', 'currency' => 1, 'branch' => 1]);
        $b = $this->backup();

        $raw = (string) file_get_contents($this->service->path($b));
        $this->assertStringStartsWith("EJBK\x01", $raw);
        $this->assertStringNotContainsString('Backup Party', $raw, 'nothing readable in the file');
        $this->assertSame(hash('sha256', $raw), $b->sha256);
        $this->assertMatchesRegularExpression('/^ej-\d{8}-\d{6}-manual-[0-9a-f]{6}\.ejbk$/', $b->file);

        $counts = json_decode($b->counts_json, true);
        $this->assertSame(DB::table('tbl_party')->count(), $counts['tbl_party']);
        $this->assertArrayNotHasKey('tbl_backup_file', $counts, 'the register is never in a backup');
        $sql = $this->service->sql($b);
        $this->assertStringContainsString('CREATE TABLE `tbl_party`', $sql);
        $this->assertStringContainsString("'Backup Party'", $sql);
        $this->assertSame((string) $party, (string) DB::table('tbl_party')->where('party_name', 'Backup Party')->value('id'));
    }

    public function test_verification_finds_a_damaged_file_and_restores_into_a_spare_database(): void
    {
        $b = $this->backup();
        [$ok, $message] = $this->service->verify($b);
        $this->assertTrue($ok, $message);
        $this->assertSame('ok', DB::table('tbl_backup_file')->where('id', $b->id)->value('verify_status'));

        // a restore test into a spare database: every table's rows match
        // on a connection of its own: CREATE DATABASE commits the open transaction, which would keep the test's rows
        config(['database.connections.backup_test_ddl' => config('database.connections.mysql')]);
        DB::connection('backup_test_ddl')->statement('CREATE DATABASE IF NOT EXISTS `'.self::SPARE.'`');
        DB::purge('backup_test_ddl');
        config(['database.connections.backup_verify.database' => self::SPARE, 'backup.verify_connection' => 'backup_verify']);
        [$ok, $message] = $this->service->verify($b);
        $this->assertTrue($ok, $message);
        $this->assertStringContainsString("every table's rows match", $message);
        $this->assertSame(DB::table('tbl_item')->count(), DB::connection('backup_verify')->table('tbl_item')->count());
        config(['backup.verify_connection' => '']);

        // one changed byte: refused, and recorded as failed
        $path = $this->service->path($b);
        @chmod($path, 0640);
        $bytes = file_get_contents($path);
        file_put_contents($path, substr($bytes, 0, -10).chr(ord($bytes[strlen($bytes) - 10]) ^ 1).substr($bytes, -9));
        [$ok, $message] = $this->service->verify($b);
        $this->assertFalse($ok);
        $this->assertStringContainsString('does not match its checksum', $message);
        $this->assertSame('failed', DB::table('tbl_backup_file')->where('id', $b->id)->value('verify_status'));

        // and a restore refuses it before touching anything
        $before = DB::table('tbl_backup_file')->count();
        try {
            $this->service->restore($b, 1);
            $this->fail('A damaged backup was restored');
        } catch (RuntimeException) {
        }
        $this->assertSame($before, DB::table('tbl_backup_file')->count(), 'no pre-restore backup was even taken');

        // another key cannot open it
        $good = $this->backup();
        config(['backup.key' => 'another-key']);
        [$ok, $message] = $this->service->verify($good);
        $this->assertFalse($ok);
        $this->assertStringContainsString('another key', $message);
    }

    public function test_rotation_keeps_monthly_manual_and_archive_backups(): void
    {
        $old = $this->backup('daily');
        $keep = $this->backup('manual');
        DB::table('tbl_backup_file')->whereIn('id', [$old->id, $keep->id])->update(['created_at' => now()->subDays(40)]);
        DB::table('tbl_backup_file')->where('id', $old->id)->update(['kind' => 'daily']); // the first of a month would be monthly
        $monthly = $this->row('tbl_backup_file', ['kind' => 'monthly', 'file' => 'ej-old-monthly.ejbk', 'created_at' => now()->subMonths(20), 'counts_json' => '{}']);

        $this->assertSame(1, $this->service->rotate());
        $this->assertFileDoesNotExist($this->service->path($old));
        $this->assertNotNull(DB::table('tbl_backup_file')->where('id', $old->id)->value('removed_at'), 'the row stays');
        $this->assertFileExists($this->service->path($keep));
        $this->assertNull(DB::table('tbl_backup_file')->where('id', $monthly)->value('removed_at'), 'a monthly backup is kept 5 years');
    }

    public function test_a_closed_year_is_archived_read_only(): void
    {
        $year = 2019;
        $dir = storage_path('app/private/archive/'.$year);
        $this->assertDirectoryDoesNotExist($dir, 'clear '.$dir.' before running this test');
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '100555666700003', 'company_name_ar' => 'شركة']);
        app(SiteConfig::class)->refresh();

        try {
            $result = $this->service->archive($year, 1);
            $files = array_keys($result['files']);
            $this->assertContains('FAF_100555666700003_2019-01-01_2019-12-31.csv', $files);
            $backup = DB::table('tbl_backup_file')->where('kind', 'archive')->where('year', $year)->first();
            $this->made[] = $backup->file;
            $this->assertContains($backup->file, $files);
            $manifest = json_decode((string) file_get_contents($dir.'/manifest.json'), true);
            foreach ($manifest['files'] as $name => $hash) {
                $this->assertSame($hash, hash_file('sha256', $dir.'/'.$name), $name);
            }
            $this->assertFalse(is_writable($dir.'/manifest.json'), 'read-only');

            $this->expectExceptionMessage('archived already');
            $this->service->archive($year, 1);
        } finally {
            foreach (glob($dir.'/*') ?: [] as $file) {
                @chmod($file, 0640);
                @unlink($file);
            }
            @rmdir($dir);
        }
    }

    public function test_the_scheduled_backup_mails_the_encrypted_file(): void
    {
        Mail::fake();
        DB::table('tbl_config')->where('id', 1)->update(['backup_email' => 'backup@example.test']);
        app(SiteConfig::class)->refresh();

        $this->assertTrue($this->service->sendNow());
        $b = DB::table('tbl_backup_file')->orderByDesc('id')->first();
        $this->made[] = $b->file;
        Mail::assertSent(BackupMail::class, fn (BackupMail $mail) => $mail->attach && str_ends_with($mail->path, '.ejbk') && $mail->backup->id === $b->id);
    }

    public function test_a_backup_email_that_fails_is_shown_on_both_pages_and_opens_an_alert(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['backup_email' => 'backup@example.com']);
        app(SiteConfig::class)->refresh();
        DB::table('tbl_system_alert')->delete();
        $open = fn () => DB::table('tbl_system_alert')->where('code', 'backup:mail')->whereNull('resolved_at')->first();
        $before = (int) DB::table('tbl_backup_file')->max('id');
        // nothing listens on port 1: the connection is refused as a broken mail server would be
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.url' => null]);
        Mail::purge('smtp');

        $this->post('/generalbac', ['backupnow' => 1])->assertRedirect('/generalbac')
            ->assertSessionHas('swal', fn (array $swal) => $swal['icon'] === 'warning' && $swal['title'] === 'Backup made, e-mail failed');
        $this->assertSame('danger', $open()->level);
        $this->assertStringContainsString('backup@example.com', $open()->message);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(BackupSettings::class)->callAction('sendNow')->assertNotified('Backup made, e-mail failed');
        $this->assertSame(2, (int) $open()->times, 'the same alert, counted again');

        // the next e-mail that is sent closes it
        Mail::fake();
        $this->post('/generalbac', ['backupnow' => 1])
            ->assertSessionHas('swal', fn (array $swal) => $swal['icon'] === 'success');
        $this->assertNull($open());
        $this->made = DB::table('tbl_backup_file')->where('id', '>', $before)->pluck('file')->all();
    }

    public function test_the_backup_goes_to_every_address_and_one_refused_does_not_stop_the_others(): void
    {
        // both pages keep the same list; a wrong address is not saved
        $kept = fn () => DB::table('tbl_config')->where('id', 1)->value('backup_email');
        $this->post('/generalbac', ['savebackupemail' => 1, 'backup_email' => 'one@example.com,Two@example.com; one@example.com', 'backup_frequency' => 12])->assertRedirect('/generalbac');
        $this->assertSame('one@example.com, two@example.com', $kept());
        $this->post('/generalbac', ['savebackupemail' => 1, 'backup_email' => 'one@example.com, wrong', 'backup_frequency' => 12])
            ->assertSessionHas('swal', fn (array $swal) => $swal['icon'] === 'error' && str_contains($swal['text'], 'wrong'));
        $this->assertSame('one@example.com, two@example.com', $kept());
        $this->get('/generalbac')->assertOk()->assertSee('value="one@example.com, two@example.com"', false);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(BackupSettings::class)->assertSet('data.backup_email', ['one@example.com', 'two@example.com'])
            ->set('data.backup_email', ['one@example.com', 'wrong'])->call('save')->assertHasFormErrors()
            ->set('data.backup_email', ['one@example.com', 'refused@example.com', 'three@example.com'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('one@example.com, refused@example.com, three@example.com', $kept());

        // a mail server that refuses one address
        $sent = new \ArrayObject;
        Mail::extend('refusing', fn () => new class($sent) extends AbstractTransport
        {
            public function __construct(private \ArrayObject $sent)
            {
                parent::__construct();
            }

            protected function doSend(SentMessage $message): void
            {
                foreach ($message->getEnvelope()->getRecipients() as $to) {
                    if (str_starts_with($to->getAddress(), 'refused')) {
                        throw new UnexpectedResponseException('550 no such user', 550);
                    }
                    $this->sent->append($to->getAddress());
                }
            }

            public function __toString(): string
            {
                return 'refusing://';
            }
        });
        config(['mail.default' => 'refusing', 'mail.mailers.refusing' => ['transport' => 'refusing']]);
        DB::table('tbl_system_alert')->delete();
        $service = app(BackupService::class);
        $this->assertTrue($service->sendNow());
        $this->made[] = DB::table('tbl_backup_file')->orderByDesc('id')->value('file');

        $this->assertSame(['one@example.com', 'three@example.com'], $sent->getArrayCopy());
        $this->assertStringContainsString('e-mailed to refused@example.com.', $service->mailFailedText());
        $message = (string) DB::table('tbl_system_alert')->where('code', 'backup:mail')->whereNull('resolved_at')->value('message');
        $this->assertStringContainsString('refused@example.com', $message);
        $this->assertStringNotContainsString('three@example.com', $message);
    }

    public function test_the_download_is_protected(): void
    {
        $b = $this->backup();
        $this->get('/downloadbackupnow?id='.$b->id)->assertOk()->assertDownload($b->file);

        // a user whose role may not open Settings > Backup gets nothing (it was open to everyone)
        $role = $this->row('tbl_role', ['name' => 'No backup role', 'allowedurls' => 'dailyreport.php']);
        $clerk = User::find($this->row('tbl_user', ['username' => 'nobackup', 'useremail' => 'nobackup@example.test', 'password' => bcrypt('x'), 'branch' => 1, 'role' => $role,
            'color' => '', 'deleted' => 0, 'dppicid' => 0, 'ipv4' => '', 'info' => '', 'notes' => '', 'last_activity' => now()]));
        $this->actingAs($clerk)->get('/downloadbackupnow?id='.$b->id)->assertForbidden();
        $this->actingAs($clerk)->get('/downloadbackupnow')->assertForbidden();
    }

    public function test_both_backup_pages_list_the_backups(): void
    {
        $b = $this->backup();
        $this->get('/generalbac')->assertOk()->assertSee('Backups')->assertSee('/downloadbackupnow?id='.$b->id, false);
        $this->post('/generalbac', ['verifybackup' => $b->id])->assertRedirect('/generalbac')
            ->assertSessionHas('swal', fn ($swal) => $swal['title'] === 'Backup verified');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(BackupSettings::class)->assertSee('Backups')->assertSee(number_format($b->rows).' rows');
    }
}
