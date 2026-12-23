<?php

namespace Tests\Feature;

use App\Filament\Pages\BackupSettings;
use App\Models\User;
use App\Services\BackupService;
use App\Services\SiteConfig;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F20: restore from an uploaded backup file (BackupService::import()) in both UIs, and the
 * Restore button of the classic Settings > Backup page.
 *
 * SAFETY: the dev database is shared. No test here replaces a table: the service is swapped for one whose
 * replaceDatabase() / migrateAfterRestore() only record that they were called — everything before them
 * (the checks, the pre-restore backup, the register, the audit log) is the real code.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/BackupRestoreUploadTest.php
 */
class BackupRestoreUploadTest extends TestCase
{
    use InsertsLegacyRows;

    private const PASSWORD = 'restore-test-password-1';

    private const OTHER_KEY = 'the-other-servers-backup-key-7f3a9c';

    private User $admin;

    private int $lastBackupId;

    private int $lastLogId;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1]); // the Classic pages, whatever the local setting
        app(SiteConfig::class)->refresh();
        $this->lastBackupId = (int) DB::table('tbl_backup_file')->max('id');
        $this->lastLogId = (int) DB::table('tbl_change_log')->max('id');

        $this->admin = User::where('role', 1)->firstOrFail();
        DB::table('tbl_user')->where('userid', $this->admin->userid)->update(['password' => bcrypt(self::PASSWORD)]);
        $this->admin->refresh();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        // the files the test made (uploaded and pre-restore backups); their rows roll back
        $service = new BackupService;
        foreach (DB::table('tbl_backup_file')->where('id', '>', $this->lastBackupId)->get() as $b) {
            $path = $service->path($b);
            if (is_file($path)) {
                @chmod($path, 0640);
                @unlink($path);
            }
        }
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ fixtures

    /** A service whose two steps that change the database only record the call. */
    private function fakeRestore(): BackupService
    {
        $fake = new class extends BackupService
        {
            /** @var list<int> the length of each SQL that would have replaced the tables */
            public array $replaced = [];

            public int $migrated = 0;

            protected function replaceDatabase(string $sql): void
            {
                $this->replaced[] = strlen($sql);
            }

            protected function migrateAfterRestore(): void
            {
                $this->migrated++;
            }
        };
        $this->app->instance(BackupService::class, $fake);

        return $fake;
    }

    /**
     * A service whose archive() records each call (and can fail with a message) and whose create() makes a
     * stand-in backup (a row and a 4-byte file) instead of a dump of the shared database; the rest of
     * archive() — the year's FTA Audit File, manifest, read-only files, audit log — is the real code.
     */
    private function fakeArchive(): BackupService
    {
        $fake = new class extends BackupService
        {
            /** @var list<array{0: int, 1: int}> [year, user] of each call */
            public array $archived = [];

            public ?string $fail = null;

            public function create(string $kind = 'daily', ?int $userId = null, ?int $year = null): object
            {
                $name = 'ej-test-'.$kind.'-'.bin2hex(random_bytes(3)).'.ejbk';
                file_put_contents($path = $this->path((object) ['kind' => $kind, 'file' => $name]), 'test');
                $id = DB::table('tbl_backup_file')->insertGetId(['kind' => $kind, 'year' => $year, 'file' => $name, 'size' => 4,
                    'sha256' => hash_file('sha256', $path), 'tables' => 1, 'rows' => 1, 'created_at' => date('Y-m-d H:i:s'), 'created_by' => (int) $userId]);

                return DB::table('tbl_backup_file')->where('id', $id)->first();
            }

            public function archive(int $year, int $userId): array
            {
                $this->archived[] = [$year, $userId];
                if ($this->fail !== null) {
                    throw new RuntimeException($this->fail);
                }

                return parent::archive($year, $userId);
            }
        };
        $this->app->instance(BackupService::class, $fake);

        return $fake;
    }

    private function removeArchive(int $year): void
    {
        $dir = storage_path('app/private/archive/'.$year);
        foreach (glob($dir.'/*') ?: [] as $file) {
            @chmod($file, 0640);
            @unlink($file);
        }
        @rmdir($dir);
    }

    /**
     * A tiny backup of this app, as BackupService::dump() writes it.
     *
     * @param  list<string>|null  $migrations  default: every migration this site knows (same version)
     */
    private function sql(?array $migrations = null, array $tables = ['migrations', 'tbl_config', 'tbl_user', 'tbl_branch', 'tbl_party'], bool $end = true): string
    {
        $migrations ??= DB::table('migrations')->orderBy('id')->pluck('migration')->all();
        $lines = ['-- Easy Jewelry backup · 9.9.9-test · 2026-01-02T03:04:05+04:00', 'SET FOREIGN_KEY_CHECKS=0;', "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';"];
        foreach ($tables as $table) {
            $lines[] = 'DROP TABLE IF EXISTS `'.$table.'`;';
            if ($table === 'migrations') {
                $lines[] = 'CREATE TABLE `migrations` (`id` int unsigned NOT NULL AUTO_INCREMENT, `migration` varchar(255) NOT NULL, `batch` int NOT NULL, PRIMARY KEY (`id`));';
                $values = [];
                foreach ($migrations as $i => $m) {
                    $values[] = "('".($i + 1)."','".$m."','1')";
                }
                $lines[] = 'INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES '.implode(',', $values).';';
                $lines[] = '-- ej:rows `migrations` '.count($migrations);
            } else {
                $lines[] = 'CREATE TABLE `'.$table.'` (`id` int NOT NULL, PRIMARY KEY (`id`));';
                $lines[] = 'INSERT INTO `'.$table.'` (`id`) VALUES (\'1\');';
                $lines[] = '-- ej:rows `'.$table.'` 1';
            }
        }
        $lines[] = 'SET FOREIGN_KEY_CHECKS=1;';
        if ($end) {
            $lines[] = '-- ej:end';
        }

        return implode("\n", $lines)."\n";
    }

    /** A backup file as another server makes it: gzip, AES-256-GCM with that server's key. */
    private function seal(string $plain, string $secret, bool $gzip = true): string
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($gzip ? gzencode($plain, 6) : $plain, 'aes-256-gcm', hash('sha256', $secret, true), OPENSSL_RAW_DATA, $iv, $tag);

        return "EJBK\x01".$iv.$tag.$cipher;
    }

    /** This site's backup key, as BackupService derives it (never printed). */
    private function ownSecret(): string
    {
        return (string) config('backup.key') !== '' ? (string) config('backup.key') : 'ej-backup|'.config('app.key');
    }

    private function upload(string $bytes, string $name = 'site-b.ejbk', ?string $key = null)
    {
        return $this->post('/generalbacupload', array_filter([
            'backupfile' => UploadedFile::fake()->createWithContent($name, $bytes),
            'backupkey' => $key,
        ]));
    }

    private function swal($response): array
    {
        $response->assertRedirect('/generalbac');

        return session('swal');
    }

    private function uploaded(): ?object
    {
        return DB::table('tbl_backup_file')->where('id', '>', $this->lastBackupId)->where('kind', 'uploaded')->orderByDesc('id')->first();
    }

    /** @return list<object> the audit log rows written by the test */
    private function logRows(): array
    {
        return DB::table('tbl_change_log')->where('id', '>', $this->lastLogId)->orderBy('id')->get()->all();
    }

    // ------------------------------------------------------------------ the tests

    public function test_classic_upload_of_a_backup_from_another_server_needs_its_key(): void
    {
        $bytes = $this->seal($this->sql(), self::OTHER_KEY);

        $swal = $this->swal($this->upload($bytes));
        $this->assertSame('Backup not accepted', $swal['title']);
        $this->assertStringContainsString('cannot be opened with this site\'s key', $swal['text']);

        $swal = $this->swal($this->upload($bytes, key: 'not-the-right-key'));
        $this->assertStringContainsString('The backup key is wrong', $swal['text']);
        $this->assertNull($this->uploaded(), 'nothing is registered for a refused file');

        $swal = $this->swal($this->upload($bytes, key: self::OTHER_KEY));
        $this->assertSame('Backup uploaded', $swal['title'], $swal['text']);
        $this->assertStringContainsString('5 tables', $swal['text']);

        $b = $this->uploaded();
        $this->assertSame('site-b.ejbk', $b->original_name);
        $this->assertSame(hash('sha256', $bytes), $b->original_sha256);
        $this->assertNotSame($b->original_sha256, $b->sha256, 're-encrypted with this site\'s key');
        $this->assertSame('ok', $b->verify_status, (string) $b->verify_message);
        $this->assertNotNull($b->made_at);
        $this->assertSame(4, (int) $b->rows - DB::table('migrations')->count());

        $service = app(BackupService::class);
        $path = $service->path($b);
        $this->assertFileExists($path);
        $this->assertStringContainsString('backups'.DIRECTORY_SEPARATOR.'uploads', $path, 'kept privately in storage/app/private/backups/uploads');
        $this->assertStringStartsWith(str_replace('\\', '/', storage_path('app/private')), str_replace('\\', '/', $path));
        $this->assertStringContainsString('-- ej:end', $service->sql($b), 'this site opens it without the other key');

        // Download and Verify work on it like on any other backup
        $this->get('/downloadbackupnow?id='.$b->id)->assertOk()->assertDownload($b->file);
        $this->assertTrue($service->verify($b)[0]);

        // the same file again is refused
        $swal = $this->swal($this->upload($bytes, key: self::OTHER_KEY));
        $this->assertStringContainsString('in the list already', $swal['text']);

        // the audit log: who, which file; never the key
        $rows = $this->logRows();
        $upload = collect($rows)->firstWhere('action', 'Uploaded');
        $this->assertNotNull($upload);
        $this->assertSame('Backup', $upload->area);
        $this->assertSame((int) $this->admin->userid, (int) $upload->user_id);
        $this->assertStringContainsString('site-b.ejbk', $upload->label);
        $this->assertStringContainsString('the backup key entered (not kept)', $upload->summary);
        foreach ($rows as $row) {
            $this->assertStringNotContainsString(self::OTHER_KEY, json_encode($row), 'the key is never logged');
        }
        $this->assertStringNotContainsString(self::OTHER_KEY, json_encode(DB::table('tbl_backup_file')->where('id', $b->id)->first()), 'nor stored');
    }

    public function test_an_app_key_works_as_the_backup_key_and_a_backup_of_this_site_needs_none(): void
    {
        // another server without BACKUP_KEY: its key is derived from its APP_KEY
        $appKey = 'base64:'.base64_encode(str_repeat('k', 32));
        $swal = $this->swal($this->upload($this->seal($this->sql(), 'ej-backup|'.$appKey), 'app-key.ejbk', $appKey));
        $this->assertSame('Backup uploaded', $swal['title'], $swal['text']);

        // a real backup made by this site, downloaded and uploaded again
        $service = app(BackupService::class);
        $made = $service->create('manual', 1);
        $bytes = (string) file_get_contents($service->path($made));
        $swal = $this->swal($this->upload($bytes, 'downloaded.ejbk'));
        $this->assertStringContainsString('in the list already', $swal['text'], 'it is the backup #'.$made->id);

        DB::table('tbl_backup_file')->where('id', $made->id)->update(['removed_at' => now()]);
        $swal = $this->swal($this->upload($bytes, 'downloaded.ejbk'));
        $this->assertSame('Backup uploaded', $swal['title'], $swal['text']);
        $b = $this->uploaded();
        $this->assertSame($made->sha256, $b->sha256, 'opened with this site\'s key: kept as it came');
        $this->assertSame($made->counts_json, $b->counts_json);
        $this->assertStringContainsString('this site\'s key', collect($this->logRows())->where('action', 'Uploaded')->last()->summary);
    }

    public function test_files_that_are_not_good_backups_are_refused_with_their_reason(): void
    {
        $own = $this->ownSecret();
        $cases = [
            'not a backup' => ['a text file, not a backup', 'This is not an Easy Jewelry backup file.'],
            'damaged (one byte changed)' => [substr_replace($good = $this->seal($this->sql(), $own), chr(ord($good[60]) ^ 1), 60, 1), 'or it is damaged'],
            'damaged (cut)' => [substr($this->seal($this->sql(), $own), 0, 200), 'or it is damaged'],
            'not compressed' => [$this->seal('-- not gzip', $own, false), 'damaged: it cannot be uncompressed'],
            'cut short' => [$this->seal($this->sql(end: false), $own), 'cut short'],
            'another app' => [$this->seal($this->sql(tables: ['migrations', 'users', 'posts']), $own), 'not a backup of this app'],
            'no header' => [$this->seal("-- some dump\n-- ej:end\n", $own), 'not a backup of this app'],
            'another app\'s migrations' => [$this->seal($this->sql(migrations: ['2014_01_01_000000_create_posts_table']), $own), 'none of its database changes belong to it'],
            'a newer version' => [$this->seal($this->sql(migrations: [...DB::table('migrations')->pluck('migration')->all(), '2099_01_01_000000_from_the_future']), $own), 'made by a newer version'],
        ];
        $files = count(glob((new BackupService)->uploadDirectory().DIRECTORY_SEPARATOR.'*') ?: []);
        foreach ($cases as $case => [$bytes, $message]) {
            $swal = $this->swal($this->upload($bytes, 'case.ejbk'));
            $this->assertSame('Backup not accepted', $swal['title'], $case);
            $this->assertStringContainsString($message, $swal['text'], $case);
        }
        $this->assertNull($this->uploaded(), 'nothing is registered');
        $this->assertCount($files, glob((new BackupService)->uploadDirectory().DIRECTORY_SEPARATOR.'*') ?: [], 'no file is left behind');

        // no file at all
        $swal = $this->swal($this->post('/generalbacupload', []));
        $this->assertStringContainsString('Choose a backup file', $swal['text']);
    }

    public function test_an_older_backup_is_accepted_and_brought_up_to_date_after_the_restore(): void
    {
        $fake = $this->fakeRestore();
        $migrator = app('migrator');
        $files = array_keys($migrator->getMigrationFiles(database_path('migrations')));
        $older = array_slice($files, 0, -2); // made before this site's last two database changes

        $swal = $this->swal($this->upload($this->seal($this->sql($older), $this->ownSecret()), 'older.ejbk'));
        $this->assertSame('Backup uploaded', $swal['title'], $swal['text']);
        $this->assertStringContainsString('older version', $swal['text']);
        $this->assertStringContainsString('2 database change(s)', $swal['text']);

        $b = $this->uploaded();
        $before = $fake->restore($b, (int) $this->admin->userid);
        $this->assertSame(1, $fake->migrated, '`migrate` runs after the restore');
        $this->assertSame(2, $before->migrations_run);
        $this->assertCount(1, $fake->replaced);
    }

    public function test_a_newer_backup_already_listed_is_refused_by_the_restore(): void
    {
        $fake = $this->fakeRestore();
        $swal = $this->swal($this->upload($this->seal($this->sql(), $this->ownSecret()), 'same.ejbk'));
        $this->assertSame('Backup uploaded', $swal['title'], $swal['text']);
        $b = $this->uploaded();

        // as if this site went back a version after the upload: the backup has a change the site does not
        $fake2 = new class extends BackupService
        {
            public bool $replaced = false;

            protected function replaceDatabase(string $sql): void
            {
                $this->replaced = true;
            }

            public function schema(string $sql): array
            {
                $s = parent::schema($sql);
                $s['newer'] = ['2099_01_01_000000_from_the_future'];

                return $s;
            }
        };
        $count = DB::table('tbl_backup_file')->count();
        try {
            $fake2->restore($b, 1);
            $this->fail('A backup of a newer version was restored');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('newer version', $e->getMessage());
        }
        $this->assertFalse($fake2->replaced);
        $this->assertSame($count, DB::table('tbl_backup_file')->count(), 'no pre-restore backup was even taken');
        $this->assertSame([], $fake->replaced);
    }

    public function test_a_non_administrator_cannot_upload_or_restore(): void
    {
        $fake = $this->fakeRestore();
        $role = $this->row('tbl_role', ['name' => 'Backup settings role', 'allowedurls' => 'generalbac.php,dailyreport.php']);
        $clerk = User::find($this->row('tbl_user', ['username' => 'backupclerk', 'useremail' => 'backupclerk@example.test', 'password' => bcrypt(self::PASSWORD), 'branch' => 1, 'role' => $role,
            'color' => '', 'deleted' => 0, 'dppicid' => 0, 'ipv4' => '', 'info' => '', 'notes' => '', 'last_activity' => now()]));
        $made = app(BackupService::class)->create('manual', 1);

        $this->actingAs($clerk);
        $this->get('/generalbac')->assertOk()->assertSee('Backups')->assertDontSee('Upload and check')->assertDontSee('id="restorebackupmodal"', false)->assertDontSee('restorebackupbtn" data-id', false);
        $this->upload($this->seal($this->sql(), $this->ownSecret()))->assertForbidden();
        $this->post('/generalbacrestore', ['restorebackup' => $made->id, 'password' => self::PASSWORD, 'confirm' => 'RESTORE'])->assertForbidden();
        $this->assertNull($this->uploaded());
        $this->assertSame([], $fake->replaced);

        // Archive a year: administrators only, in both UIs
        $archive = $this->fakeArchive();
        $this->get('/generalbac')->assertOk()->assertDontSee('id="archiveyearform"', false);
        $this->post('/generalbacarchive', ['archiveyear' => min(BackupService::archivableYears())])->assertForbidden();
        $this->assertSame([], $archive->archived, 'the service was never called');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(BackupSettings::class)->assertActionHidden('upload')->assertActionHidden('archive');
    }

    public function test_the_classic_restore_button_needs_the_password_and_restore(): void
    {
        $fake = $this->fakeRestore();
        $this->swal($this->upload($this->seal($this->sql(), self::OTHER_KEY), 'from-site-b.ejbk', self::OTHER_KEY));
        $b = $this->uploaded();
        $this->get('/generalbac')->assertOk()->assertSee('Upload and check')->assertSee('restorebackupbtn" data-id="'.$b->id.'"', false)->assertSee('from-site-b.ejbk')
            ->assertSee(BackupService::uploadLimitText());

        $count = DB::table('tbl_backup_file')->count();
        foreach ([['wrong-password', 'RESTORE'], [self::PASSWORD, 'restore'], [self::PASSWORD, '']] as [$password, $confirm]) {
            $swal = $this->swal($this->post('/generalbacrestore', ['restorebackup' => $b->id, 'password' => $password, 'confirm' => $confirm]));
            $this->assertSame('Not restored', $swal['title']);
            $this->assertSame('Enter your password and type RESTORE.', $swal['text']);
        }
        $this->assertSame([], $fake->replaced, 'nothing was replaced');
        $this->assertSame($count, DB::table('tbl_backup_file')->count(), 'not even a pre-restore backup');

        $swal = $this->swal($this->post('/generalbacrestore', ['restorebackup' => $b->id, 'password' => self::PASSWORD, 'confirm' => 'RESTORE']));
        $this->assertSame('Backup restored', $swal['title'], $swal['text']);
        $this->assertCount(1, $fake->replaced, 'the restore path ran (its last step faked)');
        $before = DB::table('tbl_backup_file')->where('id', '>', $this->lastBackupId)->where('kind', 'prerestore')->first();
        $this->assertNotNull($before, 'a backup of the current data was taken first');
        $this->assertStringContainsString($before->file, $swal['text']);
        $this->assertNotNull(DB::table('tbl_backup_file')->where('id', $b->id)->value('restored_at'));

        $restored = collect($this->logRows())->firstWhere('action', 'Restored');
        $this->assertNotNull($restored);
        $this->assertSame('Backup', $restored->area);
        $this->assertSame((int) $this->admin->userid, (int) $restored->user_id);
        $this->assertStringContainsString('from-site-b.ejbk', $restored->label);
        $this->assertStringContainsString($before->file, $restored->summary);
        foreach ($this->logRows() as $row) {
            $this->assertStringNotContainsString(self::OTHER_KEY, json_encode($row));
            $this->assertStringNotContainsString(self::PASSWORD, json_encode($row));
        }
    }

    /** Settings > Backup of Classic archives a year like the panel: the same years, service, messages and log. */
    public function test_the_classic_page_archives_a_year_like_the_panel(): void
    {
        $years = BackupService::archivableYears();
        $year = min($years);
        $this->assertDirectoryDoesNotExist(storage_path('app/private/archive/'.$year), 'clear storage/app/private/archive/'.$year.' before running this test');
        $archive = $this->fakeArchive();

        // the form: the panel's years, newest first, with the confirmation
        $page = $this->get('/generalbac')->assertOk()->assertSee('id="archiveyearform"', false)->assertSee('/generalbacarchive', false)
            ->assertSee("title: 'Archive ' + year + '?'", false)->assertDontSee('Backup page of the panel');
        foreach ($years as $y) {
            $page->assertSee('<option value="'.$y.'">'.$y.'</option>', false);
        }
        $page->assertDontSee('<option value="'.date('Y').'">', false);

        // no year, or one the picker does not offer: refused before the service
        foreach ([null, (int) date('Y'), 2017] as $bad) {
            $swal = $this->swal($this->post('/generalbacarchive', ['archiveyear' => $bad]));
            $this->assertSame(['Not archived', 'Choose the year to archive.'], [$swal['title'], $swal['text']]);
        }
        $this->assertSame([], $archive->archived);

        // the service's refusal comes back as it is
        $archive->fail = 'The year '.$year.' is archived already.';
        $swal = $this->swal($this->post('/generalbacarchive', ['archiveyear' => $year]));
        $this->assertSame(['Not archived', 'The year '.$year.' is archived already.'], [$swal['title'], $swal['text']]);
        $archive->fail = null;

        try {
            $swal = $this->swal($this->post('/generalbacarchive', ['archiveyear' => $year]));
            $this->assertSame('Year '.$year.' archived', $swal['title'], $swal['text']);
            $this->assertMatchesRegularExpression('/^\d+ file\(s\) kept\./', $swal['text']);
            $this->assertSame([[$year, (int) $this->admin->userid], [$year, (int) $this->admin->userid]], $archive->archived);
            $this->assertFileExists(storage_path('app/private/archive/'.$year.'/manifest.json'));

            // the archive backup in the list of both UIs, and the audit log entry the panel's archive writes
            $this->get('/generalbac')->assertOk()->assertSee('archive '.$year);
            $this->assertNotNull(collect($this->logRows())->first(fn ($row) => str_contains(json_encode($row, JSON_UNESCAPED_UNICODE), 'Year archive: '.$year)));
            Filament::setCurrentPanel(Filament::getPanel('admin'));
            Livewire::test(BackupSettings::class)->assertSee('archive '.$year)
                // the panel's action: the same service, so the same refusal now
                ->callAction('archive', data: ['year' => $year])->assertNotified('Not archived');
            $this->assertCount(3, $archive->archived);
        } finally {
            $this->removeArchive($year);
        }
    }

    public function test_the_panel_uploads_and_restores_through_the_same_service(): void
    {
        Storage::fake('local'); // Livewire's temporary uploads
        $fake = $this->fakeRestore();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $bytes = $this->seal($this->sql(), self::OTHER_KEY);

        Livewire::test(BackupSettings::class)
            ->assertActionVisible('upload')
            ->callAction('upload', data: ['file' => UploadedFile::fake()->createWithContent('panel.ejbk', $bytes), 'key' => 'wrong'])
            ->assertNotified('Backup not accepted');
        $this->assertNull($this->uploaded());

        Livewire::test(BackupSettings::class)
            ->callAction('upload', data: ['file' => UploadedFile::fake()->createWithContent('panel.ejbk', $bytes), 'key' => self::OTHER_KEY])
            ->assertNotified('Backup uploaded');
        $b = $this->uploaded();
        $this->assertNotNull($b);
        $this->assertSame('panel.ejbk', $b->original_name);
        $this->assertSame(hash('sha256', $bytes), $b->original_sha256);

        $page = Livewire::test(BackupSettings::class)->assertSee('panel.ejbk');
        $page->callTableAction('restore', (string) $b->id, data: ['password' => 'wrong', 'confirm' => 'RESTORE'])->assertNotified('Not restored');
        $this->assertSame([], $fake->replaced);

        Livewire::test(BackupSettings::class)
            ->callTableAction('restore', (string) $b->id, data: ['password' => self::PASSWORD, 'confirm' => 'RESTORE'])
            ->assertNotified('Backup restored');
        $this->assertCount(1, $fake->replaced);
        $this->assertSame(['Uploaded', 'Restored'], collect($this->logRows())->where('area', 'Backup')->pluck('action')->values()->all());
        foreach ($this->logRows() as $row) {
            $this->assertStringNotContainsString(self::OTHER_KEY, json_encode($row));
        }
    }

    public function test_uploaded_backups_are_never_rotated_away_nor_checked_by_the_nightly_verify(): void
    {
        $this->swal($this->upload($this->seal($this->sql(), $this->ownSecret()), 'keep.ejbk'));
        $b = $this->uploaded();
        DB::table('tbl_backup_file')->where('id', $b->id)->update(['created_at' => now()->subYears(10)]);

        app(BackupService::class)->rotate();
        $this->assertNull(DB::table('tbl_backup_file')->where('id', $b->id)->value('removed_at'));
        $this->assertFileExists(app(BackupService::class)->path($b));

        // the nightly check (ej:backup:verify) is of this site's newest backup, even when an upload is newer
        $made = app(BackupService::class)->create('manual', 1);
        DB::table('tbl_backup_file')->where('id', $b->id)->update(['created_at' => now()->addHour()]);
        $this->artisan('ej:backup:verify')->expectsOutputToContain($made->file)->assertSuccessful();
        $this->artisan('ej:backup:verify', ['id' => $b->id])->expectsOutputToContain($b->file)->assertSuccessful();
    }
}
