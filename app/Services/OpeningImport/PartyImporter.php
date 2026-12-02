<?php

namespace App\Services\OpeningImport;

use App\Filament\Resources\MetalTypes\Schemas\MetalTypeForm;
use App\Filament\Resources\Parties\Actions\PartyOpeningAction;
use App\Models\Currency;
use App\Models\MetalType;
use App\Models\Party;
use App\Models\PartyType;
use App\Services\PartyBalanceService;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\Metal;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Posts an ImportPlanner plan: every planned party is added to the branch (Add Party's columns, a free
 * placeholder contact number) and its opening saved through PartyOpeningAction::save() — the one write
 * of Edit Party Opening and of Openings > Opening Balances' Parties tab — so tbl_party, the "From"
 * shareholder, opening_editor and the "Edited" audit row are exactly what a user posting it there gets.
 * Only opening_edit_date is then set to the opening date (the page stamps today; the audit snapshot does
 * not carry it).
 *
 * Before the parties (all in the caller's ONE transaction, see run()):
 *   - the base currency AED if the site has none (as TestPartySeeder adds it; id 1 when the table is
 *     empty, the id the default shareholders already carry);
 *   - each metal of the plan that is not a metal type yet (Metal Types' Add: rate 0, stamped), and every
 *     metal of the plan traded by the branch (tbl_branch_metal_type, Metal::syncBranch());
 *   - each party type of the plan that is missing (not a partner type, TRN not waived).
 *
 * Every party carries the batch id in its description ("Import: OBI-…"): undo() deletes exactly those,
 * refused when one is named on any document (validatedeleteparty()).
 *
 * After the writes, verify() reads the parties back with the app's own balance code —
 * PartyBalanceService::balances() / metalBalances() (Party Balances) and TrialBalanceService (the Trial
 * Balance's party lines) — and compares them with the file; run() throws on any difference, so the
 * caller's transaction rolls back.
 */
final class PartyImporter
{
    public const BATCH_PREFIX = 'OBI-';

    /** @var list<string> what was set up before the parties */
    public array $setup = [];

    /** @var array<string, int> plan party key => new party id */
    public array $created = [];

    /** @var list<string> skipped (same name already in the branch, --skip-existing) */
    public array $skipped = [];

    private int $currency = 1;

    /** @var array<string, int> metal name (upper) => metal type id */
    private array $metalIds = [];

    /** @var array<string, int> party type name (upper) => id */
    private array $typeIds = [];

    /**
     * @param  array<string, mixed>  $plan  ImportPlanner::plan()
     * @param  array{branch: int, from_party?: ?int, date: string, batch: string, skip_existing?: bool}  $options
     */
    public function __construct(private readonly array $plan, private readonly array $options) {}

    public static function newBatch(): string
    {
        return self::BATCH_PREFIX.date('Ymd-His');
    }

    /** The description tag of a batch. */
    public static function tag(string $batch): string
    {
        return 'Import: '.$batch;
    }

    /** Parties of the plan whose name the branch already has: plan name => existing ids. */
    public function existing(): array
    {
        $names = [];
        foreach ($this->plan['parties'] as $party) {
            $names[mb_strtoupper(trim($party['name']))] = $party['name'];
        }

        $found = [];
        foreach (DB::table('tbl_party')->where('branch', $this->options['branch'])->get(['id', 'party_name']) as $row) {
            $key = mb_strtoupper(trim((string) $row->party_name));
            if (isset($names[$key])) {
                $found[$names[$key]][] = (int) $row->id;
            }
        }

        return $found;
    }

    /** Why the import cannot run at all (before any write), or []. */
    public function problems(): array
    {
        $problems = [];
        if (! ($this->plan['check']['ok'] ?? false)) {
            $problems[] = 'The plan\'s own check fails (see the dry run): nothing is imported.';
        }
        if (! DB::table('tbl_branch')->where('id', $this->options['branch'])->exists()) {
            $problems[] = "Branch {$this->options['branch']} does not exist.";
        }
        $from = $this->from();
        if ($from === 0) {
            $problems[] = 'The branch has no shareholder for the openings\' "From".';
        } elseif (! Party::isShareholderOf($from, $this->options['branch'])) {
            $problems[] = "Party #{$from} is not a shareholder of branch {$this->options['branch']}.";
        }
        if (($existing = $this->existing()) !== [] && ! ($this->options['skip_existing'] ?? false)) {
            $problems[] = count($existing).' parties of the file already exist in the branch (use --skip-existing to leave them out): '
                .implode(', ', array_keys($existing)).'.';
        }

        return $problems;
    }

    private function from(): int
    {
        return (int) ($this->options['from_party'] ?? 0) ?: (int) Party::defaultShareholder($this->options['branch']);
    }

    /**
     * Set up, add the parties with their openings and verify — call it inside DB::transaction(): it
     * throws (so the transaction rolls back) on a problem or a verification difference.
     *
     * @return array<string, mixed> verify()
     */
    public function run(): array
    {
        if (($problems = $this->problems()) !== []) {
            throw new RuntimeException(implode("\n", $problems));
        }

        $this->currency();
        $this->metalTypes();
        $this->partyTypes();

        $branch = (int) $this->options['branch'];
        $from = $this->from();
        $existing = $this->existing();
        $contacts = new ContactNumbers($branch, $this->currency);

        foreach ($this->plan['parties'] as $planned) {
            if (isset($existing[$planned['name']])) {
                $this->skipped[] = $planned['name'];

                continue;
            }

            $columns = $this->columns($planned, $contacts->next());
            $id = Party::createInBranches($columns, [$branch])[$branch] ?? null;
            if (! $id) {
                throw new RuntimeException("{$planned['name']}: the party could not be added.");
            }
            $party = Party::query()->findOrFail($id);

            $o = $planned['opening'];
            $data = [
                'currency_opening_balance' => $o['currency_opening_balance'],
                'currency_opening_creditdebit' => $o['currency_opening_creditdebit'],
                'currency' => $this->currency,
                'metal_opening_balance' => $o['metal_opening_balance'],
                'metal_opening_creditdebit' => $o['metal_opening_creditdebit'],
                'metal_opening_metal_type_id' => $o['metal_opening_metal'] === null ? Metal::GOLD : $this->metalIds[strtoupper($o['metal_opening_metal'])],
                'opening_from_party' => $from,
            ];
            // the Opening Balances page's own guard
            $hasAmount = (float) $data['currency_opening_balance'] != 0 || (float) $data['metal_opening_balance'] != 0;
            if ($error = Party::openingFromError($from, $party, $hasAmount && Party::takesOpeningFrom($party))) {
                throw new RuntimeException("{$planned['name']}: {$error}");
            }

            PartyOpeningAction::save($party, $data);
            DB::table('tbl_party')->where('id', $id)->update(['opening_edit_date' => $this->options['date']]);

            $this->created[$planned['key']] = $id;
        }

        BalanceCache::flush();
        $verify = $this->verify();
        if (! $verify['ok']) {
            throw new VerificationFailed($verify);
        }

        return $verify;
    }

    /** Add Party's columns for a planned party (no KYC data in the file: empty, as the legacy form posts it). */
    private function columns(array $planned, string $contact): array
    {
        $description = ($planned['code_cleaned']
            ? "Code: {$planned['code']} (old system: {$planned['old_code']})"
            : "Code: {$planned['code']} (old system)")
            .' · '.$planned['group'].' · '.self::tag($this->options['batch']);

        return [
            'type' => $this->typeIds[mb_strtoupper($planned['party_type'])],
            'party_name' => mb_substr($planned['name'], 0, 200),
            'description' => mb_substr($description, 0, 2000),
            'contact_number' => $contact,
            'email' => '',
            'trn' => '',
            'currency' => $this->currency,
            'opening_edit_date' => $this->options['date'],
            'opening_editor' => 0,
            'metal_opening_balance' => 0,
            'currency_opening_balance' => 0,
            'currency_opening_creditdebit' => 0,
            'metal_opening_creditdebit' => 0,
            'placeofbirth' => '',
            'birthday' => '0000-00-00',
            'pid' => '',
            'nationality' => '',
            'resedentialstatus' => '',
            'address' => '',
            'sourceoffund' => '',
            'politicalconnection' => '',
            'employmentstatus' => '',
            'employmentdetails' => '',
        ];
    }

    private function currency(): void
    {
        $abb = (string) ($this->plan['parties'][0]['opening']['currency'] ?? 'AED');
        $row = DB::table('tbl_currency')->where('currency_abbreviation', $abb)->first();
        if ($row) {
            $this->currency = (int) $row->id;

            return;
        }

        $empty = ! DB::table('tbl_currency')->exists();
        $currency = Currency::query()->create(($empty ? ['id' => 1] : []) + [
            'currency_abbreviation' => $abb,
            'exchange_rate' => 1,
            'primary_currency' => DB::table('tbl_currency')->where('primary_currency', 1)->exists() ? 0 : 1,
        ]);
        $this->currency = (int) $currency->id;
        $this->setup[] = "Currency {$abb} created (#{$this->currency}, rate 1".($empty ? ', base currency' : '').').';
    }

    private function metalTypes(): void
    {
        $branch = (int) $this->options['branch'];
        foreach (DB::table('tbl_metal_type')->get(['id', 'name']) as $row) {
            $this->metalIds[strtoupper((string) $row->name)] = (int) $row->id;
        }

        $traded = DB::table('tbl_branch_metal_type')->where('branch_id', $branch)->pluck('metal_type_id')->map(fn ($id) => (int) $id)->all();
        $before = $traded;
        if ($traded === []) {
            $traded = [Metal::GOLD]; // a branch with no row trades Gold (Metal::forBranch())
        }

        foreach ($this->plan['metal_types'] ?? [] as $metal) {
            $key = strtoupper($metal['name']);
            if (! isset($this->metalIds[$key])) {
                $type = MetalType::query()->create(MetalTypeForm::stamp(['name' => $metal['name'], 'rate' => 0]));
                $this->metalIds[$key] = (int) $type->getKey();
                $this->setup[] = "Metal type {$metal['name']} created (#{$type->getKey()}) with rate 0 — set its rate per pure gram on Metal Types.";
            }
            if (! in_array($this->metalIds[$key], $traded, true)) {
                $traded[] = $this->metalIds[$key];
            }
        }

        sort($traded);
        sort($before);
        if ($traded !== $before) {
            Metal::syncBranch($branch, $traded);
            $this->setup[] = 'Branch '.$branch.' trades '.implode(', ', array_map(fn ($id) => Metal::label($id), $traded)).'.';
        }
        Metal::flush();
    }

    private function partyTypes(): void
    {
        foreach (DB::table('tbl_party_type')->get(['id', 'name']) as $row) {
            $this->typeIds[mb_strtoupper((string) $row->name)] = (int) $row->id;
        }
        foreach ($this->plan['party_types'] as $type) {
            $key = mb_strtoupper($type['name']);
            if (! isset($this->typeIds[$key])) {
                $created = PartyType::query()->create(['name' => $type['name'], 'is_partner' => 0, 'no_trn' => 0]);
                $this->typeIds[$key] = (int) $created->getKey();
                $this->setup[] = "Party type {$type['name']} created (#{$created->getKey()}).";
            }
        }
        PartyType::flush();
    }

    /**
     * The imported parties read back by the app: Party Balances' numbers (PartyBalanceService) per
     * party, money and each metal, and the Trial Balance's party lines (party detail) — against the
     * file's figures; totals Debit / Credit per measure.
     */
    public function verify(): array
    {
        $ids = array_values($this->created);
        $byKey = array_flip($this->created);
        $planned = array_column($this->plan['parties'], null, 'key');
        $metalNames = [];
        foreach ($this->metalIds as $name => $id) {
            $metalNames[$id] = strtolower($name);
        }
        $measures = ['aed', ...array_values(array_unique(array_merge(['gold'], array_map('strtolower', array_column($this->plan['metal_types'] ?? [], 'name')))))];
        $blank = fn () => array_fill_keys($measures, ['dr' => 0.0, 'cr' => 0.0]);
        $add = function (array &$sum, string $m, float $v): void {
            if (round($v, 3) != 0.0) {
                $sum[$m][$v > 0 ? 'dr' : 'cr'] += abs($v);
            }
        };

        $balances = PartyBalanceService::balances($ids);
        $metals = PartyBalanceService::metalBalances($ids);

        $tb = app(TrialBalanceService::class)->build(null, null, $this->options['branch'], true);
        $tbParty = [];
        foreach ($tb['rows'] as $row) {
            if (($row['link'][0] ?? null) === 'party') {
                $tbParty[(int) $row['link'][1]] = ($row['debit'] ?? 0.0) - ($row['credit'] ?? 0.0);
            }
        }

        $file = $blank();
        $app = $blank();
        $tbTotal = ['dr' => 0.0, 'cr' => 0.0];
        $mismatches = [];
        foreach ($ids as $id) {
            $p = $planned[$byKey[$id]];
            $money = round((float) ($balances[$id][2] ?? 0.0), 2);
            $add($file, 'aed', $p['aed']);
            $add($app, 'aed', $money);
            if (abs($money - $p['aed']) >= 0.005) {
                $mismatches[] = "{$p['name']}: AED {$money} in the app, {$p['aed']} in the file.";
            }
            $tbMoney = round($tbParty[$id] ?? 0.0, 2);
            $tbTotal[$tbMoney > 0 ? 'dr' : 'cr'] += abs($tbMoney);
            if (abs($tbMoney - $p['aed']) >= 0.005) {
                $mismatches[] = "{$p['name']}: Trial Balance {$tbMoney}, file {$p['aed']}.";
            }

            $appGrams = [];
            foreach ($metals[$id] ?? [] as $metalId => $grams) {
                $name = $metalNames[$metalId] ?? 'gold';
                $appGrams[$name] = round(($appGrams[$name] ?? 0.0) + $grams, 3);
            }
            foreach (array_unique(array_merge(array_keys($appGrams), array_keys($p['grams']))) as $m) {
                $f = (float) ($p['grams'][$m] ?? 0.0);
                $a = (float) ($appGrams[$m] ?? 0.0);
                $file[$m] ??= ['dr' => 0.0, 'cr' => 0.0];
                $app[$m] ??= ['dr' => 0.0, 'cr' => 0.0];
                $add($file, $m, $f);
                $add($app, $m, $a);
                if (abs($a - $f) >= 0.0005) {
                    $mismatches[] = "{$p['name']}: {$m} {$a} g in the app, {$f} g in the file.";
                }
            }
        }

        foreach ([&$file, &$app] as &$side) {
            foreach ($side as $m => $pair) {
                $side[$m] = ['dr' => round($pair['dr'], $m === 'aed' ? 2 : 3), 'cr' => round($pair['cr'], $m === 'aed' ? 2 : 3)];
            }
        }
        unset($side);

        return [
            'ok' => $mismatches === [] && $file == $app,
            'parties' => count($ids),
            'file' => $file,
            'app' => $app,
            'trial_balance_parties' => ['dr' => round($tbTotal['dr'], 2), 'cr' => round($tbTotal['cr'], 2)],
            'trial_balance_balanced' => (bool) $tb['balanced'],
            'mismatches' => $mismatches,
        ];
    }

    /**
     * Delete the parties of a batch (their openings are columns of the row; the opening is first set to
     * zero through PartyOpeningAction::save(), so the opening audit log shows its removal). Refused, with
     * nothing deleted, when any of them is named on a document or is another opening's "From".
     *
     * @return array{deleted: int, refused: list<string>}
     */
    public static function undo(string $batch): array
    {
        if (! str_starts_with($batch, self::BATCH_PREFIX)) {
            throw new RuntimeException('Not an import batch id: '.$batch);
        }

        $parties = Party::query()->where('description', 'like', '%'.self::tag($batch).'%')->get();
        $refused = [];
        foreach ($parties as $party) {
            if (validatedeleteparty($party->getKey()) || self::inJournal($party->getKey())) {
                $refused[] = "{$party->party_name} (#{$party->getKey()})";
            }
        }
        if ($refused !== [] || $parties->isEmpty()) {
            return ['deleted' => 0, 'refused' => $refused];
        }

        DB::transaction(function () use ($parties) {
            foreach ($parties as $party) {
                PartyOpeningAction::save($party, [
                    'currency_opening_balance' => 0, 'currency_opening_creditdebit' => (int) $party->currency_opening_creditdebit,
                    'metal_opening_balance' => 0, 'metal_opening_creditdebit' => (int) $party->metal_opening_creditdebit,
                    'metal_opening_metal_type_id' => $party->metal_opening_metal_type_id, 'opening_from_party' => 0,
                ]);
                $party->delete();
            }
        });
        BalanceCache::flush();

        return ['deleted' => $parties->count(), 'refused' => []];
    }

    /** A journal line names the party (tbl_journal keeps the party id in *_account with the *_party flag). */
    private static function inJournal(int $party): bool
    {
        return DB::table('tbl_journal')
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('to_party', 1)->where('to_account', $party))
                ->orWhere(fn ($q) => $q->where('from_party', 1)->where('from_account', $party)))
            ->exists();
    }
}
