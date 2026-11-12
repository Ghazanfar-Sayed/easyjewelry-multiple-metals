<?php

namespace App\Services;

use App\Mail\BackupMail;
use App\Services\VatReturnFile\VatReturnFile;
use App\Support\Legacy;
use App\Support\SoftwareIdentity;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Backups (FTA plan F20: archive, backup and restore; the FTA's "no automatic purging" and "back up and
 * restore"). Port-era replacement of includes/backup.php / downloadbackupnow.php, which overwrote one
 * unencrypted INSERT-only backup.sql and e-mailed it as it was.
 *
 *  - create(): one dated file per backup in storage/app/private/backups — the schema (DROP / CREATE TABLE)
 *    and every row (INSERT), one statement per line, gzip-compressed and encrypted with AES-256-GCM
 *    (config backup.key, else derived from APP_KEY). Its SHA-256, table and row counts go to
 *    tbl_backup_file (never itself backed up, so a restore keeps it).
 *  - verify(): the file's checksum, decryption (GCM tag), structure and row counts — and, when a spare
 *    connection is configured (backup.verify_connection), a full restore into it compared table by table.
 *  - restore(): a backup of the current data is taken first, then the backup replaces every table.
 *  - rotate(): daily backups are kept backup.keep_daily_days, the first of each month
 *    backup.keep_monthly_months (5 years), manual / pre-restore / archive ones always; a rotated file's
 *    row stays with removed_at.
 *  - archive(): a closed year's FTA Audit File, its filed VAT return files and a backup, read-only in
 *    storage/app/private/archive/<year> with a manifest of checksums.
 *  - sendNow() / runIfDue(): the scheduled backup (every tbl_config.backup_frequency hours): a backup,
 *    rotation, and the e-mail — now with the encrypted file (or a notice when it is too big).
 */
class BackupService
{
    private const MAGIC = "EJBK\x01";

    // ------------------------------------------------------------------ creating

    public function directory(): string
    {
        $dir = storage_path('app/private/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        return $dir;
    }

    /**
     * Make a backup.
     *
     * @param  string  $kind  daily / manual / prerestore / archive (the first daily of a month becomes monthly)
     * @return object the tbl_backup_file row
     */
    public function create(string $kind = 'daily', ?int $userId = null, ?int $year = null): object
    {
        if ($kind === 'daily' && ! DB::table('tbl_backup_file')->whereIn('kind', ['daily', 'monthly'])
            ->where('created_at', '>=', date('Y-m-01 00:00:00'))->exists()) {
            $kind = 'monthly';
        }

        $name = 'ej-'.date('Ymd-His').'-'.$kind.'-'.bin2hex(random_bytes(3)).'.ejbk';
        $path = $this->directory().DIRECTORY_SEPARATOR.$name;

        [$gz, $counts] = $this->dump();
        file_put_contents($path, $this->encrypt($gz));
        @chmod($path, 0440);

        $id = DB::table('tbl_backup_file')->insertGetId([
            'kind' => $kind,
            'year' => $year,
            'file' => $name,
            'size' => filesize($path),
            'sha256' => hash_file('sha256', $path),
            'tables' => count($counts),
            'rows' => array_sum($counts),
            'counts_json' => json_encode($counts),
            'created_at' => date('Y-m-d H:i:s'),
            'created_by' => $userId ?? (int) Legacy::userId(),
        ]);

        ChangeLog::exported('Backup ('.$kind.')', $name, (string) DB::table('tbl_backup_file')->where('id', $id)->value('sha256'));

        return DB::table('tbl_backup_file')->where('id', $id)->first();
    }

    /**
     * The database as SQL, one statement per line, gzip-compressed.
     *
     * @return array{0: string, 1: array<string, int>} the compressed SQL and the rows of each table
     */
    private function dump(): array
    {
        $pdo = DB::connection()->getPdo();
        $tmp = tempnam(sys_get_temp_dir(), 'ejbk');
        $gz = gzopen($tmp, 'wb6');
        $write = fn (string $line) => gzwrite($gz, $line."\n");

        $write('-- Easy Jewelry backup · '.SoftwareIdentity::productVersion().' · '.date('c'));
        $write('SET FOREIGN_KEY_CHECKS=0;');
        $write("SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';");

        $counts = [];
        $skip = config('backup.skip_tables', []);
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (in_array($table, $skip, true)) {
                continue;
            }
            $create = (array) DB::selectOne('SHOW CREATE TABLE `'.$table.'`');
            $write('DROP TABLE IF EXISTS `'.$table.'`;');
            $write(preg_replace('/\s*\R\s*/', ' ', (string) array_values($create)[1]).';');

            $rows = 0;
            $batch = [];
            $columns = null;
            foreach (DB::table($table)->cursor() as $record) {
                $record = (array) $record;
                $columns ??= '(`'.implode('`, `', array_keys($record)).'`)';
                $batch[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $record)).')';
                $rows++;
                if (count($batch) === 200) {
                    $write('INSERT INTO `'.$table.'` '.$columns.' VALUES '.implode(',', $batch).';');
                    $batch = [];
                }
            }
            if ($batch !== []) {
                $write('INSERT INTO `'.$table.'` '.$columns.' VALUES '.implode(',', $batch).';');
            }
            $write('-- ej:rows `'.$table.'` '.$rows);
            $counts[$table] = $rows;
        }
        $write('SET FOREIGN_KEY_CHECKS=1;');
        $write('-- ej:end');
        gzclose($gz);

        $data = (string) file_get_contents($tmp);
        @unlink($tmp);

        return [$data, $counts];
    }

    // ------------------------------------------------------------------ encryption

    private function key(): string
    {
        $key = (string) config('backup.key');
        if ($key === '') {
            $key = 'ej-backup|'.(string) config('app.key');
        }

        return hash('sha256', $key, true);
    }

    private function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('The backup could not be encrypted.');
        }

        return self::MAGIC.$iv.$tag.$cipher;
    }

    private function decrypt(string $data): string
    {
        if (! str_starts_with($data, self::MAGIC) || strlen($data) < strlen(self::MAGIC) + 28) {
            throw new RuntimeException('This is not an Easy Jewelry backup file.');
        }
        $offset = strlen(self::MAGIC);
        $plain = openssl_decrypt(substr($data, $offset + 28), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, substr($data, $offset, 12), substr($data, $offset + 12, 16));
        if ($plain === false) {
            throw new RuntimeException('The backup cannot be decrypted: it was changed or damaged, or it was made with another key (BACKUP_KEY / APP_KEY).');
        }

        return $plain;
    }

    // ------------------------------------------------------------------ reading, verifying

    public function path(object $backup): string
    {
        return $this->directory().DIRECTORY_SEPARATOR.basename((string) $backup->file);
    }

    /** The backup's SQL, after its checksum and decryption are checked. */
    public function sql(object $backup): string
    {
        $path = $this->path($backup);
        if (! is_file($path)) {
            throw new RuntimeException('The backup file is missing: '.$backup->file);
        }
        if ($backup->sha256 && hash_file('sha256', $path) !== $backup->sha256) {
            throw new RuntimeException('The backup file does not match its checksum: it was changed or damaged.');
        }
        $sql = gzdecode($this->decrypt((string) file_get_contents($path)));
        if ($sql === false) {
            throw new RuntimeException('The backup cannot be uncompressed.');
        }

        return $sql;
    }

    /**
     * Check a backup and record the result.
     *
     * @return array{0: bool, 1: string}
     */
    public function verify(object $backup): array
    {
        try {
            $sql = $this->sql($backup);
            if (! str_contains($sql, "\n-- ej:end")) {
                throw new RuntimeException('The backup is cut short (no end mark).');
            }
            preg_match_all('/^-- ej:rows `([^`]+)` (\d+)$/m', $sql, $m);
            $found = array_combine($m[1], array_map('intval', $m[2]));
            $expected = json_decode((string) $backup->counts_json, true) ?: [];
            if ($found != $expected) {
                throw new RuntimeException('The tables or rows in the file differ from the register ('.count($found).' tables found, '.count($expected).' expected).');
            }

            $message = 'Checksum, decryption and structure verified: '.count($found).' tables, '.number_format(array_sum($found)).' rows.';
            $spare = (string) config('backup.verify_connection');
            if ($spare !== '') {
                $connection = DB::connection($spare);
                $this->runSql($connection, $sql);
                foreach ($expected as $table => $rows) {
                    $restored = (int) $connection->table($table)->count();
                    if ($restored !== (int) $rows) {
                        throw new RuntimeException('Restored into '.$spare.': '.$table.' has '.$restored.' rows, the backup '.$rows.'.');
                    }
                }
                $message .= ' Restored into the spare database "'.$spare.'" and every table\'s rows match.';
            }
            $ok = true;
        } catch (Throwable $e) {
            [$ok, $message] = [false, $e->getMessage()];
            Log::error('Backup verification failed for '.$backup->file.': '.$message);
        }

        DB::table('tbl_backup_file')->where('id', $backup->id)->update([
            'verified_at' => date('Y-m-d H:i:s'), 'verify_status' => $ok ? 'ok' : 'failed', 'verify_message' => mb_substr($message, 0, 500),
        ]);
        // FTA plan F21: the administrators hear of a backup that fails its check
        $ok ? SystemAlerts::resolve('backup:verify')
            : SystemAlerts::raise('backup:verify', 'danger', 'A backup failed its check', $backup->file.': '.$message, '/generalbac');

        return [$ok, $message];
    }

    /** Run a backup's statements (one per line) on a connection. */
    private function runSql(Connection $connection, string $sql): void
    {
        foreach (preg_split('/\R/', $sql) as $line) {
            if ($line === '' || str_starts_with($line, '--')) {
                continue;
            }
            $connection->unprepared($line);
        }
    }

    // ------------------------------------------------------------------ restoring

    /**
     * Replace the database with a backup. A backup of the current data is taken first (kind prerestore);
     * the backup is checked before anything is touched.
     *
     * @return object the pre-restore backup
     */
    public function restore(object $backup, int $userId): object
    {
        $sql = $this->sql($backup); // refuses a damaged / changed file before anything is touched
        $before = $this->create('prerestore', $userId);

        @set_time_limit(0);
        ChangeLog::quietly(fn () => $this->runSql(DB::connection(), $sql));
        app(SiteConfig::class)->refresh();

        DB::table('tbl_backup_file')->where('id', $backup->id)->update(['restored_at' => date('Y-m-d H:i:s')]);
        ChangeLog::exported('Restored backup', $backup->file.' (the data before it: '.$before->file.')');

        return $before;
    }

    // ------------------------------------------------------------------ rotation

    /** Remove the files of daily / monthly backups past their keeping time; their rows stay. @return int files removed */
    public function rotate(): int
    {
        $limits = [
            'daily' => date('Y-m-d H:i:s', strtotime('-'.max(1, (int) config('backup.keep_daily_days', 30)).' days')),
            'monthly' => date('Y-m-d H:i:s', strtotime('-'.max(12, (int) config('backup.keep_monthly_months', 60)).' months')),
        ];
        $removed = 0;
        foreach ($limits as $kind => $before) {
            foreach (DB::table('tbl_backup_file')->where('kind', $kind)->whereNull('removed_at')->where('created_at', '<', $before)->get() as $old) {
                $path = $this->path($old);
                if (is_file($path)) {
                    @chmod($path, 0640);
                    @unlink($path);
                }
                DB::table('tbl_backup_file')->where('id', $old->id)->update(['removed_at' => date('Y-m-d H:i:s')]);
                $removed++;
            }
        }

        return $removed;
    }

    // ------------------------------------------------------------------ year archive

    /**
     * Archive a closed year: its FTA Audit File, the files of its filed VAT returns and a backup, read-only
     * in storage/app/private/archive/<year> with manifest.json (the SHA-256 of every file).
     *
     * @return array{dir: string, files: array<string, string>, notes: list<string>}
     */
    public function archive(int $year, int $userId): array
    {
        if ($year >= (int) date('Y')) {
            throw new RuntimeException('Only a year that has ended can be archived.');
        }
        $dir = storage_path('app/private/archive/'.$year);
        if (is_file($dir.'/manifest.json')) {
            throw new RuntimeException('The year '.$year.' is archived already.');
        }
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        [$from, $to] = [$year.'-01-01', $year.'-12-31'];
        $notes = [];
        $files = [];

        $faf = app(FafExportService::class);
        $data = $faf->build($from, $to);
        if (($problems = $faf->check($data)) === []) {
            $csv = $faf->csv($data);
            file_put_contents($dir.'/'.FafExportService::fileName($data), $csv);
            $files[FafExportService::fileName($data)] = hash('sha256', $csv);
        } else {
            $notes[] = 'No FTA Audit File: '.implode(' ', $problems);
        }

        foreach (DB::table('tbl_vat_return')->where('status', 'filed')->where('period_from', '>=', $from)->where('period_to', '<=', $to)->orderBy('period_from')->get() as $return) {
            foreach (['xlsx', 'xml'] as $format) {
                [$name, , $content] = app(VatReturnFile::class)->render($format, (string) $return->period_from, (string) $return->period_to);
                file_put_contents($dir.'/'.$name, $content);
                $files[$name] = hash('sha256', $content);
            }
        }

        $backup = $this->create('archive', $userId, $year);
        copy($this->path($backup), $dir.'/'.$backup->file);
        $files[$backup->file] = (string) $backup->sha256;

        file_put_contents($dir.'/manifest.json', json_encode([
            'year' => $year, 'created_at' => date('c'), 'software' => SoftwareIdentity::productVersion(),
            'company' => cfg('company_name'), 'trn' => cfg('trn'), 'files' => $files, 'notes' => $notes,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        foreach (glob($dir.'/*') ?: [] as $file) {
            @chmod($file, 0440);
        }
        ChangeLog::exported('Year archive', $year.' ('.count($files).' files)', hash('sha256', (string) file_get_contents($dir.'/manifest.json')));

        return ['dir' => $dir, 'files' => $files, 'notes' => $notes];
    }

    // ------------------------------------------------------------------ the scheduled backup

    /** Hours since the last scheduled backup. */
    public function hoursSinceLastBackup(): float
    {
        $last = DB::table('tbl_backup')->where('id', 1)->value('last_backup');

        return $last ? (time() - strtotime((string) $last)) / 3600 : PHP_FLOAT_MAX;
    }

    public function isDue(): bool
    {
        return $this->hoursSinceLastBackup() >= (int) cfg('backup_frequency', 24);
    }

    /**
     * A backup now, rotation, and the e-mail to tbl_config.backup_email (the encrypted file, or a notice
     * when it is too big). True when the backup was made; the e-mail is best effort.
     */
    public function sendNow(): bool
    {
        try {
            $backup = $this->create('daily');
            $this->rotate();
        } catch (Throwable $e) {
            Log::error('Backup failed: '.$e->getMessage());
            SystemAlerts::raise('backup:failed', 'danger', 'The backup failed', $e->getMessage(), '/generalbac'); // FTA plan F21

            return false;
        }
        DB::table('tbl_backup')->updateOrInsert(['id' => 1], ['last_backup' => date('Y-m-d H:i:s')]);
        SystemAlerts::resolve('backup:failed');
        SystemAlerts::resolve('backup:missing');

        $email = (string) cfg('backup_email');
        if ($email !== '') {
            try {
                $attach = $backup->size <= (int) config('backup.mail_attach_max_mb', 20) * 1024 * 1024;
                Mail::to($email, (string) cfg('company_name'))->send(new BackupMail($this->path($backup), $backup, $attach));
            } catch (Throwable $e) {
                Log::error('Backup e-mail failed: '.$e->getMessage());
            }
        }

        return true;
    }

    /** Legacy behaviour: every page load (and the hourly schedule) checks whether a backup is due. */
    public function runIfDue(): bool
    {
        // never from a test run: its rows roll back, the files it wrote would not
        if (! config('legacy.backup_enabled') || app()->runningUnitTests() || ! $this->isDue()) {
            return false;
        }

        return $this->sendNow();
    }

    /** @return list<object> the register, newest first */
    public function list(int $limit = 200): array
    {
        return DB::table('tbl_backup_file as b')->leftJoin('tbl_user as u', 'u.userid', '=', 'b.created_by')
            ->orderByDesc('b.created_at')->orderByDesc('b.id')->limit($limit)->get(['b.*', 'u.username'])->all();
    }
}
