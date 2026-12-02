<?php

namespace App\Console\Commands;

use App\Models\Party;
use App\Models\PartyType;
use App\Models\User;
use App\Services\OpeningImport\ImportPlanner;
use App\Services\OpeningImport\PartyImporter;
use App\Services\OpeningImport\TrialBalanceReport;
use App\Services\OpeningImport\VerificationFailed;
use App\Services\PartyBalanceService;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\Metal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Party opening balances of a new client from the old system's Trial Balance reports (App\Services\
 * OpeningImport): every party of the receivable / payable ledgers with its AED and gold / silver opening
 * (Dr / Cr), "From" the branch's default shareholder.
 *
 *   php artisan ej:opening-import --dir="C:\path\to\reports" --dry-run [--out=plan.json]   plan + check, read-only
 *   php artisan ej:opening-import --dir="C:\path\to\reports" [--date=01/12/2026] [--user=email] [--skip-existing]
 *   php artisan ej:opening-import --undo=OBI-20261202-101500
 *
 * The dry run reads the site inside a READ ONLY transaction that is rolled back, writes the plan as JSON
 * and checks that the planned openings, read back the way the app reads a party opening, give the file's
 * party totals. The import (PartyImporter) runs in ONE transaction: base currency / metal types / party
 * types it needs, then each party through PartyOpeningAction::save() (as Opening Balances posts it), then
 * reads them back with Party Balances' and the Trial Balance's code — any difference rolls it all back.
 * Every party carries the batch id in its description; --undo deletes exactly that batch.
 *
 * The folder holds "TRIAL BALANCE- DETAILED <date>.xls" (With Zero Balance: Yes — every party) and,
 * optionally, the short "TRIAL BALANCE <date>.xls" (only balances), which is reconciled against it.
 * Other files in the folder (stock reports …) are not read.
 */
class OpeningImport extends Command
{
    protected $signature = 'ej:opening-import
        {--dir= : folder with the old system\'s trial balance reports (.xls / .xlsx)}
        {--dry-run : plan and check only, nothing is written}
        {--out= : where to write the plan JSON (default: the system temp folder)}
        {--branch=1 : branch the parties open in}
        {--from= : the shareholder (partner party id) on the other side of the openings; default the branch\'s default shareholder}
        {--date= : opening date (dd/mm/yyyy or yyyy-mm-dd); default the report\'s "As on" date}
        {--user= : useremail of the user the openings are recorded under (default: the first super admin)}
        {--skip-existing : leave out the parties whose name the branch already has (otherwise the import is refused)}
        {--undo= : delete the parties of an import batch (OBI-…) instead of importing}
        {--zero-parties : also plan the parties without a balance (the detailed report lists them all)}
        {--include= : party roles to import, comma separated (default customer,supplier,other_payable,intercompany; also staff, other_receivable)}
        {--role=* : CODE:role to override a row\'s role (role customer, supplier, other_payable, other_receivable, intercompany, staff or account)}
        {--type=* : role:Party Type Name to override the party type a role gets}';

    protected $description = 'Import the party opening balances from the old system\'s trial balance (--dry-run to plan only, --undo to remove a batch)';

    public function handle(): int
    {
        if ($this->option('undo')) {
            return $this->undo((string) $this->option('undo'));
        }

        $dir = rtrim((string) $this->option('dir'), '\\/');
        if ($dir === '' || ! is_dir($dir)) {
            $this->error('Give the folder of the reports: --dir="C:\\path\\to\\reports".');

            return self::FAILURE;
        }

        [$detailedFile, $shortFile] = $this->files($dir);
        if ($detailedFile === null) {
            $this->error('No trial balance report (.xls / .xlsx with "TRIAL BALANCE" in its name) in '.$dir);

            return self::FAILURE;
        }

        try {
            $detailed = TrialBalanceReport::fromFile($detailedFile);
            $short = $shortFile ? TrialBalanceReport::fromFile($shortFile) : null;
        } catch (Throwable $e) {
            $this->error('Cannot read the trial balance: '.$e->getMessage());

            return self::FAILURE;
        }
        if (! $detailed->withZero) {
            $this->warn('The trial balance lists only balances ("With Zero Balance :No"); parties without a balance are not in it.');
        }

        $options = $this->siteOptions((int) $this->option('branch')) + [
            'zero_parties' => (bool) $this->option('zero-parties'),
            'roles' => $this->pairs($this->option('role')),
            'type_names' => $this->pairs($this->option('type')),
        ];
        if ($this->option('include')) {
            $options['include_roles'] = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('include')))));
        }
        if ($this->option('date')) {
            $options['date'] = (string) todbdate((string) $this->option('date'), '');
            if ($options['date'] === '') {
                $this->error('Not a date: '.$this->option('date'));

                return self::FAILURE;
            }
        }

        $plan = (new ImportPlanner($detailed, $short, $options))->plan();
        $plan['meta']['files'] = array_values(array_filter([basename($detailedFile), $shortFile ? basename($shortFile) : null]));

        $out = (string) ($this->option('out') ?: sys_get_temp_dir().DIRECTORY_SEPARATOR.'ej-opening-import-plan.json');
        file_put_contents($out, json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $this->report($plan);
        $this->newLine();
        $this->line('Plan written to '.$out);

        if ($this->option('dry-run')) {
            return $plan['check']['ok'] ? self::SUCCESS : self::FAILURE;
        }

        return $this->import($plan);
    }

    /** Post the plan (PartyImporter) in one transaction and show what the app now reads. */
    private function import(array $plan): int
    {
        $this->newLine();
        if (! $this->login()) {
            return self::FAILURE;
        }

        $batch = PartyImporter::newBatch();
        $importer = new PartyImporter($plan, [
            'branch' => (int) $this->option('branch'),
            'from_party' => $this->option('from') !== null ? (int) $this->option('from') : null,
            'date' => $plan['meta']['opening_date'],
            'batch' => $batch,
            'skip_existing' => (bool) $this->option('skip-existing'),
        ]);

        if (($problems = $importer->problems()) !== []) {
            foreach ($problems as $problem) {
                $this->error($problem);
            }
            $this->error('Nothing was imported.');

            return self::FAILURE;
        }

        try {
            $verify = DB::transaction(fn () => $importer->run());
        } catch (VerificationFailed $e) {
            $this->error('VERIFY FAILED — the import was rolled back, nothing was written:');
            foreach ($e->verify['mismatches'] as $m) {
                $this->error('  '.$m);
            }
            $this->verifyTable($e->verify);

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error('The import was rolled back, nothing was written: '.$e->getMessage());

            return self::FAILURE;
        }

        foreach ($importer->setup as $line) {
            $this->warn($line);
        }
        foreach ($importer->skipped as $name) {
            $this->line("Skipped (already in the branch): {$name}");
        }
        $this->info(count($importer->created)." parties imported, batch {$batch} (undo: php artisan ej:opening-import --undo={$batch}).");

        $this->verifyTable($verify);
        $this->info('VERIFY OK: Party Balances and the Trial Balance read the imported parties exactly as the file.');
        $this->appReports((int) $this->option('branch'));

        return self::SUCCESS;
    }

    private function undo(string $batch): int
    {
        if (! $this->login()) {
            return self::FAILURE;
        }

        try {
            $result = PartyImporter::undo($batch);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($result['refused'] !== []) {
            $this->error('Undo refused, nothing deleted: these parties are named on a document or opening:');
            foreach ($result['refused'] as $party) {
                $this->error('  '.$party);
            }

            return self::FAILURE;
        }
        if ($result['deleted'] === 0) {
            $this->warn("No party carries the batch {$batch}.");

            return self::FAILURE;
        }

        $this->info("{$result['deleted']} parties of batch {$batch} deleted (their openings set to zero first, in the opening audit log).");
        $this->line('Currency, metal types and party types the import created are kept.');

        return self::SUCCESS;
    }

    /** Act as a user, so opening_editor and the audit rows name them (Legacy::userId()). */
    private function login(): bool
    {
        $user = $this->option('user')
            ? User::query()->where('useremail', $this->option('user'))->first()
            : User::query()->where('role', 1)->where('deleted', 0)->orderBy('userid')->first();
        if (! $user) {
            $this->error($this->option('user') ? 'User not found: '.$this->option('user') : 'No super admin to record the openings under: pass --user=.');

            return false;
        }
        Auth::login($user);
        $this->line("Recorded as {$user->useremail} (#{$user->userid}).");

        return true;
    }

    private function verifyTable(array $verify): void
    {
        $rows = [];
        foreach ($verify['file'] as $m => $f) {
            $dec = $m === 'aed' ? 2 : 3;
            $a = $verify['app'][$m] ?? ['dr' => 0.0, 'cr' => 0.0];
            $rows[] = [$m === 'aed' ? 'AED' : ucfirst($m).' g', number_format($f['dr'], $dec), number_format($f['cr'], $dec),
                number_format($a['dr'], $dec), number_format($a['cr'], $dec), $f == $a ? 'OK' : 'DIFF'];
        }
        $this->table(['Measure', 'File Dr', 'File Cr', 'Party Balances Dr', 'Party Balances Cr', ''], $rows);
        $this->line(sprintf('Trial Balance, the imported parties\' lines: Dr %s / Cr %s; the Trial Balance is %s.',
            number_format($verify['trial_balance_parties']['dr'], 2), number_format($verify['trial_balance_parties']['cr'], 2),
            $verify['trial_balance_balanced'] ? 'balanced' : 'NOT balanced'));
    }

    /** What Party Balances and the Trial Balance show for the branch now. */
    private function appReports(int $branch): void
    {
        BalanceCache::flush();
        $parties = DB::table('tbl_party')->where('branch', $branch)->get(['id', 'type']);
        $balances = PartyBalanceService::balances($parties->pluck('id'));
        $metals = PartyBalanceService::metalBalances($parties->pluck('id'));
        $names = Metal::options();

        $byType = [];
        foreach ($parties as $p) {
            $t = PartyType::name($p->type);
            $byType[$t] ??= ['n' => 0, 'aed' => [0.0, 0.0], 'metals' => []];
            $byType[$t]['n']++;
            $money = round((float) ($balances[$p->id][2] ?? 0.0), 2);
            if ($money != 0.0) {
                $byType[$t]['aed'][$money > 0 ? 0 : 1] += abs($money);
            }
            foreach ($metals[$p->id] ?? [] as $metal => $grams) {
                $grams = round($grams, 3);
                if ($grams == 0.0) {
                    continue;
                }
                $name = $names[$metal] ?? 'Gold';
                $byType[$t]['metals'][$name] ??= [0.0, 0.0];
                $byType[$t]['metals'][$name][$grams > 0 ? 0 : 1] += abs($grams);
            }
        }
        $this->newLine();
        $this->line('Party Balances of the branch, per party type (Dr / Cr):');
        $this->table(['Party type', 'Parties', 'AED', 'Metal (pure g)'], array_map(fn ($t, $v) => [
            $t, $v['n'], number_format($v['aed'][0], 2).' / '.number_format($v['aed'][1], 2),
            implode('; ', array_map(fn ($m, $s) => $m.' '.number_format($s[0], 3).' / '.number_format($s[1], 3), array_keys($v['metals']), $v['metals'])),
        ], array_keys($byType), $byType));

        $tb = app(TrialBalanceService::class)->build(null, null, $branch);
        $this->line('Trial Balance of the branch (as Reports > Trial Balance shows it):');
        $this->table(['Account', 'Debit', 'Credit'], array_merge(array_map(fn ($r) => [
            trim(($r['code'] ? $r['code'].' · ' : '').$r['label']), $r['debit'] ? number_format($r['debit'], 2) : '', $r['credit'] ? number_format($r['credit'], 2) : '',
        ], $tb['rows']), [['TOTAL', number_format($tb['debit'], 2), number_format($tb['credit'], 2)]]));
    }

    /** [detailed (or the only one), short | null]: the report listing zero balances is the master. */
    private function files(string $dir): array
    {
        $found = array_values(array_filter(
            glob($dir.DIRECTORY_SEPARATOR.'*') ?: [],
            fn (string $f) => is_file($f) && preg_match('/trial\s*balance/i', basename($f)) && preg_match('/\.(xlsx?|csv)$/i', $f),
        ));
        usort($found, fn ($a, $b) => (int) (stripos(basename($b), 'detail') !== false) <=> (int) (stripos(basename($a), 'detail') !== false));

        return [$found[0] ?? null, $found[1] ?? null];
    }

    /** What the site already has, read-only: branch, default shareholder, party types, base currency. */
    private function siteOptions(int $branch): array
    {
        $own = DB::transactionLevel() === 0;
        if ($own) {
            DB::statement('SET TRANSACTION READ ONLY');
            DB::beginTransaction();
        }

        try {
            $from = $this->option('from') !== null ? (int) $this->option('from') : Party::defaultShareholder($branch);
            if ($from && ! Party::isShareholderOf($from, $branch)) {
                $this->warn("Party #{$from} is not a shareholder of branch {$branch}: the openings would be refused.");
            }

            return [
                'branch' => $branch,
                'branch_name' => (string) (DB::table('tbl_branch')->where('id', $branch)->value('name') ?? "Branch {$branch}"),
                'from_party' => $from ?: null,
                'from_name' => $from ? Party::nameOf($from) : 'none — the branch has no shareholder',
                'metal_types' => DB::table('tbl_metal_type')->pluck('id', 'name')->map(fn ($id) => (int) $id)->all(),
                'party_types' => DB::table('tbl_party_type')->pluck('id', 'name')->map(fn ($id) => (int) $id)->all(),
                'currency' => $this->currency(),
            ];
        } finally {
            if ($own) {
                DB::rollBack();
            }
        }
    }

    /** The base currency; warns when the site has none yet (a fresh database has no tbl_currency row). */
    private function currency(): string
    {
        $abb = DB::table('tbl_currency')->where('primary_currency', 1)->value('currency_abbreviation');
        if ($abb === null) {
            $this->warn('This site has no base currency yet (tbl_currency is empty): AED must be created before the import.');
        }
        if (($n = DB::table('tbl_party')->whereNotIn('type', PartyType::partnerIds())->count()) > 0) {
            $this->warn("This site already has {$n} parties: an import would add to them (same names are not merged).");
        }

        return (string) ($abb ?? 'AED');
    }

    /** ["CODE:value", …] => [CODE => value] */
    private function pairs(array $values): array
    {
        $pairs = [];
        foreach ($values as $value) {
            if (str_contains((string) $value, ':')) {
                [$key, $val] = explode(':', (string) $value, 2);
                $pairs[trim($key)] = trim($val);
            }
        }

        return $pairs;
    }

    private function report(array $plan): void
    {
        $meta = $plan['meta'];
        $this->info("{$meta['company']} — trial balance as on {$meta['as_on']}, parties open on {$meta['opening_date']} in {$meta['branch']['name']}");
        $this->line('Other side of every opening ("From"): '.$meta['from_shareholder']['name'].($meta['from_shareholder']['id'] ? ' (#'.$meta['from_shareholder']['id'].')' : ''));

        foreach ($plan['warnings'] as $warning) {
            $this->warn($warning);
        }
        $r = $plan['reconcile_short_vs_detailed'];
        if ($r['checked']) {
            $r['differences'] === []
                ? $this->line("Short vs detailed trial balance: all {$r['matched']} rows with a balance agree.")
                : $this->warn("Short vs detailed trial balance:\n  ".implode("\n  ", $r['differences']));
        }

        foreach ($plan['metal_types'] as $metal) {
            $this->line("Metal {$metal['name']}: {$metal['parties']} parties — ".($metal['exists'] ? "metal type #{$metal['id']}" : 'NOT a metal type of this site yet'));
        }

        // parties per type
        $this->newLine();
        $this->table(['Party type', 'New?', 'Roles', 'Parties'], array_map(fn ($t) => [
            $t['name'], $t['exists'] ? 'exists #'.$t['id'] : 'create', implode(', ', $t['roles']), $t['parties'],
        ], $plan['party_types']));

        $withMetal = fn (array $p, string $m) => $p['grams'][$m] ?? 0.0;
        $count = fn (callable $f) => count(array_filter($plan['parties'], $f));
        $this->line(sprintf(
            '%d parties: %d with AED, %d with gold, %d with silver, %d with no balance; %d codes cleaned.',
            count($plan['parties']),
            $count(fn ($p) => $p['aed'] != 0.0),
            $count(fn ($p) => $withMetal($p, 'gold') != 0.0),
            $count(fn ($p) => $withMetal($p, 'silver') != 0.0),
            $count(fn ($p) => $p['aed'] == 0.0 && $p['grams'] === []),
            $count(fn ($p) => $p['code_cleaned']),
        ));

        $cleaned = array_filter($plan['parties'], fn ($p) => $p['code_cleaned']);
        if ($cleaned !== []) {
            $this->newLine();
            $this->line('Codes cleaned (the app accepts letters, digits, inner dots / dashes):');
            $this->table(['Old code', 'New code', 'Party'], array_map(fn ($p) => [$p['old_code'], $p['code'], $p['name']], array_slice(array_values($cleaned), 0, 40)));
            if (count($cleaned) > 40) {
                $this->line('… '.(count($cleaned) - 40).' more in the JSON.');
            }
        }

        $roles = array_filter($plan['parties'], fn ($p) => ! in_array($p['role'], ['customer', 'supplier'], true));
        if ($roles !== []) {
            $this->line('Not plain customers / suppliers:');
            $this->table(['Code', 'Party', 'Role', 'Type', 'AED', 'Metal'], array_map(fn ($p) => [
                $p['code'], $p['name'], $p['role'], $p['party_type'], $this->money($p['aed']), $this->metals($p['grams']),
            ], array_values($roles)));
        }

        // left out
        $ex = $plan['excluded'];
        $this->newLine();
        $this->line('Rows with a balance inside the party groups that are NOT imported:');
        $this->table(['Code', 'Name', 'Group', 'AED', 'Metal', 'Why'], array_map(fn ($e) => [
            $e['code'], $e['name'], $e['group'], $this->money($e['aed']), $this->metals($e['grams']), $e['reason'],
        ], $ex['in_party_groups']));
        $this->line('Other rows with a balance (accounts, capital, stock, P&L — entered manually): '
            .implode(', ', array_map(fn ($top, $n) => "{$top} {$n}", array_keys($ex['other_rows_with_balance_by_top_group']), $ex['other_rows_with_balance_by_top_group'])));

        // the check
        $check = $plan['check'];
        $this->newLine();
        $this->info('CHECK — the planned openings read back the way the app reads a party opening, against the file:');
        $rows = [];
        foreach ([...$check['parties_by_group'], ['group' => 'TOTAL'] + $this->totalRow($check['parties_total'])] as $row) {
            foreach (['aed' => 'AED', 'gold' => 'Gold g', 'silver' => 'Silver g'] as $m => $label) {
                if (! isset($row[$m])) {
                    continue;
                }
                $dec = $m === 'aed' ? 2 : 3;
                $rows[] = [
                    $row['group'], $label,
                    number_format($row[$m]['file_dr'], $dec), number_format($row[$m]['file_cr'], $dec),
                    number_format($row[$m]['app_dr'], $dec), number_format($row[$m]['app_cr'], $dec),
                    $row[$m]['ok'] ? 'OK' : 'DIFF',
                ];
            }
        }
        $this->table(['Group', 'Measure', 'File Dr', 'File Cr', 'App Dr', 'App Cr', ''], $rows);

        $rows = [];
        foreach ($check['report_group_totals'] as $g) {
            foreach (['aed' => 'AED', 'gold' => 'Gold g', 'silver' => 'Silver g'] as $m => $label) {
                $dec = $m === 'aed' ? 2 : 3;
                $e = $g[$m];
                $rows[] = [
                    $g['group'], $label,
                    number_format($e['report_dr'], $dec).' / '.number_format($e['report_cr'], $dec),
                    number_format($e['parties_dr'], $dec).' / '.number_format($e['parties_cr'], $dec),
                    number_format($e['left_out_dr'], $dec).' / '.number_format($e['left_out_cr'], $dec),
                    $e['ok'] ? 'OK' : 'DIFF',
                ];
            }
        }
        $this->line('Against the report\'s printed group totals (Dr / Cr):');
        $this->table(['Report group', 'Measure', 'Report total', 'Imported parties', 'Left out', ''], $rows);

        $s = $check['shareholder_from_side'];
        $this->line(sprintf(
            'The "From" shareholder takes the other side: AED %s, gold %s g, silver %s g (until the rest of the openings is entered).',
            $this->side($s['aed'], 2), $this->side($s['gold'] ?? 0.0, 3), $this->side($s['silver'] ?? 0.0, 3),
        ));
        $check['ok'] ? $this->info('CHECK PASSED: the party openings equal the file in AED, gold and silver, Debit and Credit.') : $this->error('CHECK FAILED — see the DIFF rows.');

        foreach ($plan['questions'] as $q) {
            $this->warn('? '.$q);
        }
    }

    private function totalRow(array $total): array
    {
        $row = [];
        foreach ($total['file'] as $m => $f) {
            $row[$m] = ['file_dr' => $f['dr'], 'file_cr' => $f['cr'], 'app_dr' => $total['app'][$m]['dr'], 'app_cr' => $total['app'][$m]['cr'],
                'ok' => $f['dr'] == $total['app'][$m]['dr'] && $f['cr'] == $total['app'][$m]['cr']];
        }

        return $row;
    }

    private function money(float $value): string
    {
        return $value == 0.0 ? '' : number_format(abs($value), 2).($value > 0 ? ' Dr' : ' Cr');
    }

    private function side(float $value, int $dec): string
    {
        return $value == 0.0 ? '0' : number_format(abs($value), $dec).($value > 0 ? ' Dr' : ' Cr');
    }

    private function metals(array $grams): string
    {
        return implode(', ', array_map(fn ($m, $g) => ucfirst($m).' '.number_format(abs($g), 3).($g > 0 ? ' Dr' : ' Cr'), array_keys($grams), $grams));
    }
}
