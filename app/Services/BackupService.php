<?php

namespace App\Services;

use App\Mail\BackupMail;
use App\Services\Reports\ReportScheduler;
use App\Services\VatReturnFile\VatReturnFile;
use App\Support\Legacy;
use App\Support\SoftwareIdentity;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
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
 *  - import(): a backup file an administrator uploads (downloaded from this site or another one running
 *    this app) is checked like verify() does, re-encrypted with this site's key when it was made with
 *    another one, kept in storage/app/private/backups/uploads and registered as kind "uploaded" — it is
 *    then restored through restore() like any other. Uploaded backups are never rotated away.
 *  - schema(): the database changes (migrations) a backup has against this site: a backup made by a newer
 *    version is refused, an older one is brought up to date by `migrate` right after the restore.
 */
class BackupService
{
    private const MAGIC = "EJBK\x01";

    /** The kind of a backup an administrator uploaded (BackupService::import()). */
    public const UPLOADED = 'uploaded';

    /** Tables every backup of this app has: a file without them is not one of its backups. */
    private const CORE_TABLES = ['migrations', 'tbl_config', 'tbl_user', 'tbl_branch', 'tbl_party'];

    /** Why the e-mail of the last sendNow() failed (mailError()). */
    private ?string $mailError = null;

    /** @var list<string> the addresses the last sendNow() could not e-mail */
    private array $mailFailed = [];

    public const NOT_A_BACKUP = 'This is not an Easy Jewelry backup file.';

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
        $plain = $this->open($data, $this->key());
        if ($plain === false) {
            throw new RuntimeException('The backup cannot be decrypted: it was changed or damaged, or it was made with another key (BACKUP_KEY / APP_KEY).');
        }

        return $plain;
    }

    /** The file's content opened with one key; false when the key does not open it (or the file was changed). */
    private function open(string $data, string $key): string|false
    {
        if (! str_starts_with($data, self::MAGIC) || strlen($data) < strlen(self::MAGIC) + 28) {
            throw new RuntimeException(self::NOT_A_BACKUP);
        }
        $offset = strlen(self::MAGIC);

        return openssl_decrypt(substr($data, $offset + 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($data, $offset, 12), substr($data, $offset + 12, 16));
    }

    /**
     * The keys a backup key typed by an administrator can stand for: another server's BACKUP_KEY, or its
     * APP_KEY (from which the key is derived when BACKUP_KEY is blank), with or without "base64:".
     *
     * @return list<string>
     */
    private function keysFrom(string $secret): array
    {
        $secret = trim($secret);
        $keys = [$secret, 'ej-backup|'.$secret];
        if (! str_starts_with($secret, 'base64:')) {
            $keys[] = 'ej-backup|base64:'.$secret;
        }

        return array_map(fn (string $k) => hash('sha256', $k, true), $keys);
    }

    // ------------------------------------------------------------------ reading, verifying

    public function path(object $backup): string
    {
        $dir = ($backup->kind ?? '') === self::UPLOADED ? $this->uploadDirectory() : $this->directory();

        return $dir.DIRECTORY_SEPARATOR.basename((string) $backup->file);
    }

    /** Where uploaded backups are kept (private, outside the web root). */
    public function uploadDirectory(): string
    {
        $dir = $this->directory().DIRECTORY_SEPARATOR.'uploads';
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        return $dir;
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
        $sql = @gzdecode($this->decrypt((string) file_get_contents($path)));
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
     * Replace the database with a backup. The backup is checked before anything is touched (a backup made
     * by a newer version of the app is refused), a backup of the current data is taken first (kind
     * prerestore), and a backup made by an older version is brought up to date with `migrate` after it.
     *
     * @return object the pre-restore backup (migrations_run: the database changes run after the restore)
     */
    public function restore(object $backup, int $userId): object
    {
        $sql = $this->sql($backup); // refuses a damaged / changed file before anything is touched
        $schema = $this->schema($sql);
        if ($schema['newer'] !== []) {
            throw new RuntimeException($this->newerMessage($schema['newer']));
        }
        $before = $this->create('prerestore', $userId);

        @set_time_limit(0);
        ChangeLog::quietly(fn () => $this->replaceDatabase($sql));
        unset($sql);
        $before->migrations_run = 0;
        if ($schema['older'] !== []) {
            ChangeLog::quietly(fn () => $this->migrateAfterRestore());
            $before->migrations_run = count($schema['older']);
        }
        app(SiteConfig::class)->refresh();

        DB::table('tbl_backup_file')->where('id', $backup->id)->update(['restored_at' => date('Y-m-d H:i:s')]);
        $original = (string) ($backup->original_name ?? '');
        ChangeLog::backup('Restored', $backup->file.($original !== '' ? ' ('.$original.')' : ''), array_filter([
            'backup' => '#'.$backup->id.' '.$backup->kind.', made '.(($backup->made_at ?? null) ?: $backup->created_at),
            'data before the restore' => $before->file,
            'database changes run after it' => $before->migrations_run ?: null,
        ]));

        return $before;
    }

    /** The step that replaces every table. Tests replace it: it must never run against a shared database. */
    protected function replaceDatabase(string $sql): void
    {
        $this->runSql(DB::connection(), $sql);
    }

    /** Bring a restored backup made by an older version of the app up to date. Tests replace it. */
    protected function migrateAfterRestore(): void
    {
        Artisan::call('migrate', ['--force' => true]);
    }

    // ------------------------------------------------------------------ schema versions

    /**
     * The database changes (migrations) of a backup against this site's. "older": this site's migrations
     * the backup does not have (run after a restore); "newer": the backup's migrations this site does not
     * know — neither as a file nor in its migrations table (a newer version made it); "known": how many of
     * the backup's this site knows.
     *
     * @return array{backup: list<string>, older: list<string>, newer: list<string>, known: int}
     */
    public function schema(string $sql): array
    {
        $inBackup = [];
        $offset = 0;
        while (($at = strpos($sql, "\nINSERT INTO `migrations` ", $offset)) !== false) {
            $end = strpos($sql, "\n", $at + 1);
            $line = substr($sql, $at + 1, $end === false ? null : $end - $at - 1);
            preg_match_all("/\\('[^']*','([^']+)','[^']*'\\)/", $line, $m);
            array_push($inBackup, ...$m[1]);
            $offset = $at + 1;
        }
        $inBackup = array_values(array_unique($inBackup));

        $migrator = app('migrator');
        $files = array_keys($migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths())));
        $known = array_unique(array_merge($files, DB::table('migrations')->pluck('migration')->all()));

        return [
            'backup' => $inBackup,
            'older' => array_values(array_diff($files, $inBackup)),
            'newer' => array_values(array_diff($inBackup, $known)),
            'known' => count(array_intersect($inBackup, $known)),
        ];
    }

    /** @param  list<string>  $newer */
    private function newerMessage(array $newer): string
    {
        return 'This backup was made by a newer version of the app: it has '.count($newer).' database change(s) this site does not have yet (for example '
            .$newer[0].'). Update this site to that version first, then restore it.';
    }

    // ------------------------------------------------------------------ uploading

    /** The largest backup file that can be uploaded, in bytes: PHP's upload_max_filesize and post_max_size, and BACKUP_UPLOAD_MAX_MB. */
    public static function uploadLimit(): int
    {
        $limits = array_filter([
            self::iniBytes((string) ini_get('upload_max_filesize')),
            self::iniBytes((string) ini_get('post_max_size')),
            max(1, (int) config('backup.upload_max_mb', 64)) * 1024 * 1024,
        ], fn (int $bytes) => $bytes > 0); // 0: no limit

        return min($limits);
    }

    /** The upload limit as the forms show it: "64 MB (PHP upload_max_filesize 2G, post_max_size 2G; BACKUP_UPLOAD_MAX_MB 64)". */
    public static function uploadLimitText(): string
    {
        return self::megabytes(self::uploadLimit()).' (PHP upload_max_filesize '.ini_get('upload_max_filesize').', post_max_size '.ini_get('post_max_size')
            .'; BACKUP_UPLOAD_MAX_MB '.max(1, (int) config('backup.upload_max_mb', 64)).')';
    }

    public static function megabytes(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / 1048576, 1), '0'), '.').' MB';
    }

    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return 0;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /**
     * Take in a backup file an administrator uploaded: check it (header, decryption, structure, that it is
     * a backup of this app and not of a newer version) like verify() does, keep it in
     * storage/app/private/backups/uploads — re-encrypted with this site's key when another key opened it —
     * and register it as kind "uploaded". Nothing is restored here: that is restore(), with its own
     * confirmation.
     *
     * @param  string  $source  the uploaded file (a temporary file; the caller removes it)
     * @param  string|null  $secret  the backup key of the server the file was made on (its BACKUP_KEY, or its
     *                               APP_KEY when that was blank). Used for this call only: never stored or logged.
     * @return array{backup: object, notes: list<string>}
     *
     * @throws RuntimeException with a message for the administrator when the file is refused
     */
    public function import(string $source, string $originalName, ?string $secret, int $userId): array
    {
        $originalName = mb_substr(basename(str_replace('\\', '/', $originalName)), 0, 255) ?: 'backup.ejbk';
        $size = is_file($source) ? (int) filesize($source) : 0;
        if ($size === 0) {
            throw new RuntimeException('The file is empty or did not arrive.');
        }
        if ($size > self::uploadLimit()) {
            throw new RuntimeException('The file is bigger than the upload limit ('.self::megabytes(self::uploadLimit()).').');
        }

        $data = (string) file_get_contents($source);
        if (! str_starts_with($data, self::MAGIC) || strlen($data) < strlen(self::MAGIC) + 28) {
            throw new RuntimeException(self::NOT_A_BACKUP.' Choose a .ejbk file downloaded from Settings > Backup.');
        }
        $originalSha = hash('sha256', $data);

        // this site's key first, then the key typed for this file
        $ownKey = true;
        $plain = $this->open($data, $this->key());
        $secret = trim((string) $secret);
        if ($plain === false && $secret !== '') {
            $ownKey = false;
            foreach ($this->keysFrom($secret) as $key) {
                if (($plain = $this->open($data, $key)) !== false) {
                    break;
                }
            }
        }
        unset($secret, $key);
        if ($plain === false) {
            throw new RuntimeException($ownKey
                ? 'The file cannot be opened with this site\'s key: it was made on another server (enter that server\'s backup key), or it is damaged.'
                : 'The backup key is wrong: the file cannot be opened with it, nor with this site\'s key. (If the key is right, the file is damaged.)');
        }

        $sql = @gzdecode($plain);
        if ($sql === false) {
            throw new RuntimeException('The backup file is damaged: it cannot be uncompressed.');
        }
        $info = $this->inspect($sql);
        unset($sql);

        $same = DB::table('tbl_backup_file')->whereNull('removed_at')
            ->where(fn ($q) => $q->where('sha256', $originalSha)->orWhere('original_sha256', $originalSha))->first();
        if ($same) {
            throw new RuntimeException('This backup is in the list already (#'.$same->id.', '.$same->kind.', '.date('d/m/Y H:i', strtotime((string) $same->created_at)).').');
        }

        $bytes = $ownKey ? $data : $this->encrypt($plain);
        unset($data, $plain);
        $name = 'ej-'.date('Ymd-His').'-'.self::UPLOADED.'-'.bin2hex(random_bytes(3)).'.ejbk';
        $path = $this->uploadDirectory().DIRECTORY_SEPARATOR.$name;
        file_put_contents($path, $bytes);
        @chmod($path, 0440);
        unset($bytes);

        $id = DB::table('tbl_backup_file')->insertGetId([
            'kind' => self::UPLOADED,
            'file' => $name,
            'original_name' => $originalName,
            'size' => filesize($path),
            'sha256' => hash_file('sha256', $path),
            'original_sha256' => $originalSha,
            'tables' => count($info['counts']),
            'rows' => array_sum($info['counts']),
            'counts_json' => json_encode($info['counts']),
            'created_at' => date('Y-m-d H:i:s'),
            'made_at' => $info['made_at'],
            'created_by' => $userId,
        ]);

        // the same check as the Verify button, recorded on the row
        [$ok, $message] = $this->verify(DB::table('tbl_backup_file')->where('id', $id)->first());
        if (! $ok) {
            @chmod($path, 0640);
            @unlink($path);
            DB::table('tbl_backup_file')->where('id', $id)->delete();
            throw new RuntimeException('The uploaded backup failed its check: '.$message);
        }

        ChangeLog::backup('Uploaded', $originalName.' → '.$name, array_filter([
            'size' => number_format($size).' bytes',
            'sha256' => $originalSha,
            'made' => $info['made_at'],
            'version' => $info['version'],
            'opened with' => $ownKey ? 'this site\'s key' : 'the backup key entered (not kept)',
        ]));

        return ['backup' => DB::table('tbl_backup_file')->where('id', $id)->first(), 'notes' => $info['notes']];
    }

    /**
     * Check a backup's SQL: the header of this app, the end mark, the tables (each with its CREATE TABLE
     * and row count), the core tables of this app, and its database changes against this site's.
     *
     * @return array{counts: array<string, int>, made_at: ?string, version: ?string, notes: list<string>}
     */
    public function inspect(string $sql): array
    {
        $first = substr($sql, 0, (int) strpos($sql."\n", "\n"));
        if (! str_starts_with($first, '-- Easy Jewelry backup')) {
            throw new RuntimeException('This file is not a backup of this app (it has no Easy Jewelry header).');
        }
        if (! str_contains($sql, "\n-- ej:end")) {
            throw new RuntimeException('The backup file is damaged: it is cut short (no end mark).');
        }
        preg_match_all('/^-- ej:rows `([^`]+)` (\d+)$/m', $sql, $m);
        $counts = array_combine($m[1], array_map('intval', $m[2]));
        if ($counts === []) {
            throw new RuntimeException('The backup file is damaged: it has no tables.');
        }
        foreach (array_keys($counts) as $table) {
            if (! str_contains($sql, "\nCREATE TABLE `".$table.'` ')) {
                throw new RuntimeException('The backup file is damaged: the table '.$table.' has no definition.');
            }
        }
        if ($missing = array_diff(self::CORE_TABLES, array_keys($counts))) {
            throw new RuntimeException('This file is not a backup of this app: it has no '.implode(', ', $missing).' table.');
        }
        if ($inside = array_intersect(config('backup.skip_tables', []), array_keys($counts))) {
            throw new RuntimeException('This file is not a backup of this app: it holds '.implode(', ', $inside).', which a backup never does.');
        }

        $schema = $this->schema($sql);
        if ($schema['newer'] !== []) {
            if ($schema['known'] === 0) {
                throw new RuntimeException('This file is not a backup of this app: none of its database changes belong to it.');
            }
            throw new RuntimeException($this->newerMessage($schema['newer']));
        }

        $parts = explode(' · ', $first);
        $made = isset($parts[2]) && strtotime(trim($parts[2])) ? date('Y-m-d H:i:s', strtotime(trim($parts[2]))) : null;
        $notes = [];
        if ($schema['older'] !== []) {
            $notes[] = 'It was made by an older version of the app: the '.count($schema['older']).' database change(s) it does not have are run right after a restore.';
        }

        return ['counts' => $counts, 'made_at' => $made, 'version' => isset($parts[1]) ? trim($parts[1]) : null, 'notes' => $notes];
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
     * The years the "Archive a year" pickers of both UIs offer: last year back to ten years ago (not
     * before 2018, when UAE VAT began), newest first. @return list<int>
     */
    public static function archivableYears(): array
    {
        return range((int) date('Y') - 1, max(2018, (int) date('Y') - 10));
    }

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
     * A backup now, rotation, and the e-mail to every address of tbl_config.backup_email, one e-mail each so
     * that an address refused does not keep it from the others (the encrypted file, or a notice when it is too big). True when the backup was made; an e-mail that could not be sent is in
     * mailError() and opens the "backup:mail" system alert, closed by the next e-mail that is sent.
     */
    public function sendNow(): bool
    {
        $this->mailError = null;
        $this->mailFailed = [];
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

        if (trim((string) cfg('backup_email')) !== '') {
            $this->mail($backup);
        }
        if ($this->mailError === null) {
            SystemAlerts::resolve('backup:mail'); // sent to all, or no address to send to any more
        } else {
            Log::error('Backup e-mail failed: '.$this->mailError);
            SystemAlerts::raise('backup:mail', 'danger', 'The backup e-mail could not be sent',
                'The backup '.$backup->file.' was made and is kept on the server, but it could not be e-mailed to '.implode(', ', $this->mailFailed).'. '.$this->mailError, '/generalbac');
        }

        return true;
    }

    /** E-mail a backup to every backup address; what failed goes to mailError and mailFailed. */
    private function mail(object $backup): void
    {
        [$emails, $error] = ReportScheduler::recipients((string) cfg('backup_email'));
        if ($error !== null) {
            $this->mailError = $error;
            $this->mailFailed = [(string) cfg('backup_email')];

            return;
        }

        $attach = $backup->size <= (int) config('backup.mail_attach_max_mb', 20) * 1024 * 1024;
        $reasons = [];
        foreach ($emails as $i => $email) {
            try {
                Mail::to($email, (string) cfg('company_name'))->send(new BackupMail($this->path($backup), $backup, $attach));
            } catch (Throwable $e) {
                $reasons[] = $e->getMessage();
                if (! $e instanceof UnexpectedResponseException) {
                    // the mail server cannot be reached or refuses the login: the other addresses would only wait for the same
                    $this->mailFailed = [...$this->mailFailed, ...array_slice($emails, $i)];
                    break;
                }
                $this->mailFailed[] = $email;
            }
        }
        $this->mailError = $reasons === [] ? null : implode(' ', array_unique($reasons));
    }

    /**
     * The backup addresses typed in Settings > Backup, as they are kept ("a@x.com, b@y.com"), or why they
     * cannot be used. None is allowed: the backup then stays on the server only.
     *
     * @return array{0: string, 1: ?string}
     */
    public static function emailList(string $typed): array
    {
        if (trim($typed, " ,;\t\r\n") === '') {
            return ['', null];
        }
        [$emails, $error] = ReportScheduler::recipients($typed);

        return [implode(', ', $emails), $error ?? (strlen(implode(', ', $emails)) > 1000 ? 'The addresses are too long.' : null)];
    }

    /** Why the e-mail of the last sendNow() failed; null when it was sent or no address is set. */
    public function mailError(): ?string
    {
        return $this->mailError;
    }

    /** What the backup pages say after sendNow() made a backup whose e-mail failed. */
    public function mailFailedText(): string
    {
        return 'The backup was made and is kept on the server, but it could not be e-mailed to '.implode(', ', $this->mailFailed).'. The reason is in System Alerts.';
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
