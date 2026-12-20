<?php

namespace App\Support;

use App\Models\VatCode;
use App\Services\IncomeAuditService;
use App\Services\SiteConfig;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Income Debit / Credit (port-era, no legacy file): a document like Enter Cheque in "Credit Party"
 * mode (App\Support\ChequePayment), but for income and in both directions — QuickBooks' invoice /
 * credit memo for a service or a charge that is not a metal sale.
 *
 *  - DEBIT_PARTY (1, the default): the party owes the company. Dr party (total) / Cr each line's income
 *    account (subtotal) / Cr VAT Payable (vat). Printed as "Tax Invoice" when it carries VAT.
 *  - CREDIT_PARTY (2): income given back (a refund, rebate or discount). Dr each line's income account /
 *    Dr VAT Payable / Cr party (total). Printed as "Tax Credit Note" when it carries VAT; its Reference
 *    is then the number of the original document.
 *
 * Tables tbl_income_main (header) + tbl_income (lines). A line is on an income-side account only
 * (ACCOUNT_TYPES: Sales Income, Other Income) with an output VAT code of tbl_vat_code (kind "item":
 * SR / ZR / EX / OS; SR by default); its VAT and total are always computed here (save()), never taken
 * from the posted form. One number sequence for both directions: "INC-{id}".
 *
 * Shared by the Classic pages (enterincome / viewincomes / viewincome / editincome / incomeprint) and
 * the panel's print route (admin.print.income); the reports read the stored rows (Phase 2). save() and
 * delete() also write the Income Audit Log (App\Services\IncomeAuditService), so every UI is logged.
 */
final class IncomeDocument
{
    public const DEBIT_PARTY = 1;

    public const CREDIT_PARTY = 2;

    public const OPTIONS = [
        self::DEBIT_PARTY => 'Debit party',
        self::CREDIT_PARTY => 'Credit party',
    ];

    /** The number prefix: one sequence for both directions. */
    public const PREFIX = 'INC-';

    /** tbl_account types a line may use: 3 Sales Income, 4 Other Income (accounttypename()). */
    public const ACCOUNT_TYPES = [3, 4];

    /** The VAT code a new line starts with (Standard Rated). */
    public const DEFAULT_VAT_CODE = 'SR';

    public const MAIN_TABLE = 'tbl_income_main';

    public const LINES_TABLE = 'tbl_income';

    /** A posted / stored direction; anything unknown is Debit party. */
    public static function direction(mixed $value): int
    {
        return (int) $value === self::CREDIT_PARTY ? self::CREDIT_PARTY : self::DEBIT_PARTY;
    }

    public static function isCredit(mixed $value): bool
    {
        return self::direction($value) === self::CREDIT_PARTY;
    }

    public static function label(mixed $value): string
    {
        return self::OPTIONS[self::direction($value)];
    }

    /** "INC-12" */
    public static function number(int|string $id): string
    {
        return self::PREFIX.(int) $id;
    }

    /** What the document does to the party's balance: +1 the party owes more (Debit), -1 less (Credit). */
    public static function partySign(mixed $direction): int
    {
        return self::isCredit($direction) ? -1 : 1;
    }

    /**
     * The income-side accounts a line may use, id => "Other Income > [Sub >] 4010 Commission", scoped to
     * the branch like the cheque's line accounts (all branches when $branch is 0 / null / not numeric).
     *
     * @return array<int, string>
     */
    public static function accountOptions(int|string|null $branch): array
    {
        $query = DB::table('tbl_account')->whereIn('type', self::ACCOUNT_TYPES);
        Legacy::scope($query, 'branch', $branch);

        $options = [];
        foreach ($query->orderBy('type')->orderBy('code')->orderBy('name')->get() as $row) {
            $label = AccountCodes::label($row->code ?? null, $row->name);
            $options[(int) $row->id] = accounttypename($row->type).' > '
                .((int) $row->type === (int) $row->parentcategory ? '' : fetchsubaccountname($row->parentcategory).' > ')
                .$label;
        }

        return $options;
    }

    /** Whether the account is an income-side account (ACCOUNT_TYPES). */
    public static function isIncomeAccount(int|string|null $account): bool
    {
        return (int) $account > 0
            && DB::table('tbl_account')->where('id', (int) $account)->whereIn('type', self::ACCOUNT_TYPES)->exists();
    }

    /**
     * The output VAT codes a line may carry (tbl_vat_code kind "item": SR / ZR / EX / OS), code => [label, rate].
     *
     * @return array<string, array{label: string, rate: float}>
     */
    public static function vatCodes(): array
    {
        static $codes = null;
        if ($codes !== null) {
            return $codes;
        }

        $codes = [];
        foreach (DB::table('tbl_vat_code')->where('kind', 'item')->orderBy('id')->get() as $row) {
            $codes[(string) $row->code] = ['label' => VatCode::label($row), 'rate' => (float) $row->rate];
        }
        if ($codes === []) {
            $codes[self::DEFAULT_VAT_CODE] = ['label' => 'SR — Standard Rated', 'rate' => (float) cfg('vat_rate', 5)];
        }

        return $codes;
    }

    /** The rate of an output VAT code (0 for an unknown one). */
    public static function vatRate(string $code): float
    {
        return self::vatCodes()[$code]['rate'] ?? 0.0;
    }

    /**
     * One line as stored: VAT = subtotal × rate, rounded to 2 decimals; total = subtotal + VAT.
     *
     * @return array{subtotal: float, vat_code: string, vat_rate: float, vat: float, total: float}
     */
    public static function lineAmounts(float $subtotal, string $code): array
    {
        $code = isset(self::vatCodes()[$code]) ? $code : self::DEFAULT_VAT_CODE;
        $rate = self::vatRate($code);
        $vat = round($subtotal * $rate / 100, 2);

        return ['subtotal' => $subtotal, 'vat_code' => $code, 'vat_rate' => $rate, 'vat' => $vat, 'total' => round($subtotal + $vat, 6)];
    }

    /**
     * The lines of a posted form (parallel arrays account[] / memoi[] / amount[] / vat_code[]); a row with
     * neither an account nor an amount is an empty row and is skipped.
     *
     * @param  array<int, mixed>  $accounts
     * @param  array<int, mixed>  $memos
     * @param  array<int, mixed>  $amounts
     * @param  array<int, mixed>  $codes
     * @return list<array{account: int, memo: string, subtotal: float, vat_code: string}>
     */
    public static function linesFrom(array $accounts, array $memos, array $amounts, array $codes): array
    {
        $lines = [];
        foreach (array_keys($accounts + $amounts) as $i) {
            $account = (int) ($accounts[$i] ?? 0);
            $amount = (float) str_replace(',', '', (string) ($amounts[$i] ?? 0));
            if ($account <= 0 && $amount == 0.0) {
                continue;
            }
            $lines[] = [
                'account' => $account,
                'memo' => mb_substr(trim((string) ($memos[$i] ?? '')), 0, 500),
                'subtotal' => $amount,
                'vat_code' => (string) ($codes[$i] ?? self::DEFAULT_VAT_CODE),
            ];
        }

        return $lines;
    }

    /**
     * Why the document cannot be saved, or null: a party, at least one line, every line on an
     * income-side account with a positive amount and a known output VAT code.
     *
     * @param  list<array{account: int, memo?: string, subtotal: float, vat_code?: string}>  $lines
     */
    public static function error(mixed $party, array $lines): ?string
    {
        if ((int) $party <= 0 || ! DB::table('tbl_party')->where('id', (int) $party)->exists()) {
            return 'Select the party.';
        }
        if ($lines === []) {
            return 'Add at least one line with an income account and an amount.';
        }

        $income = DB::table('tbl_account')->whereIn('id', array_map(fn ($line) => (int) $line['account'], $lines))
            ->whereIn('type', self::ACCOUNT_TYPES)->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($lines as $n => $line) {
            $row = 'Line '.($n + 1).': ';
            if ((int) $line['account'] <= 0) {
                return $row.'select the income account.';
            }
            if (! in_array((int) $line['account'], $income, true)) {
                return $row.'only Sales Income and Other Income accounts can be used.';
            }
            if ((float) $line['subtotal'] <= 0) {
                return $row.'enter an amount above zero (to give income back, choose Credit party).';
            }
            if (isset($line['vat_code']) && ! isset(self::vatCodes()[(string) $line['vat_code']])) {
                return $row.'choose a VAT code.';
            }
        }

        return null;
    }

    /**
     * Write the document and its lines in one transaction (a new one when $id is null, else replace the
     * header and every line of $id). VAT and totals are computed from the lines (lineAmounts()).
     *
     * @param  array{date: string, party: int, direction: int, currency: int, exchangerate: float, reference?: string, memo?: string, branch: int}  $header
     * @param  list<array{account: int, memo?: string, subtotal: float, vat_code?: string}>  $lines
     * @return int the document id
     */
    public static function save(array $header, array $lines, int $userId, ?int $id = null): int
    {
        $computed = array_map(fn (array $line) => [
            'account' => (int) $line['account'],
            'memo' => mb_substr((string) ($line['memo'] ?? ''), 0, 500),
        ] + self::lineAmounts((float) $line['subtotal'], (string) ($line['vat_code'] ?? self::DEFAULT_VAT_CODE)), $lines);

        $subtotal = array_sum(array_column($computed, 'subtotal'));
        $vat = round(array_sum(array_column($computed, 'vat')), 2);
        $now = date('Y-m-d H:i:s');

        $main = [
            'date' => $header['date'],
            'party' => (int) $header['party'],
            'direction' => self::direction($header['direction'] ?? null),
            'currency' => (int) $header['currency'] ?: 1,
            'exchangerate' => (float) $header['exchangerate'] > 0 ? (float) $header['exchangerate'] : 1.0,
            'reference' => mb_substr(trim((string) ($header['reference'] ?? '')), 0, 100),
            'memo' => mb_substr(trim((string) ($header['memo'] ?? '')), 0, 500),
            'subtotal' => $subtotal,
            'vat' => $vat,
            'total' => round($subtotal + $vat, 6),
        ];

        return DB::transaction(function () use ($id, $main, $computed, $header, $userId, $now): int {
            // the audit log (IncomeAuditService): the document as it was, before the edit replaces it
            $added = $id === null;
            $before = $added ? null : IncomeAuditService::captureState($id);
            if ($added) {
                $id = (int) DB::table(self::MAIN_TABLE)->insertGetId($main + [
                    'branch' => (int) $header['branch'],
                    'creator' => $userId,
                    'created_at' => $now,
                ]);
            } else {
                DB::table(self::MAIN_TABLE)->where('id', $id)->update($main + ['editor' => $userId, 'edited_at' => $now]);
                DB::table(self::LINES_TABLE)->where('income_id', $id)->delete();
            }

            foreach ($computed as $line) {
                DB::table(self::LINES_TABLE)->insert(['income_id' => $id] + $line);
            }

            // inside the transaction: a change that cannot be logged is not kept (an edit without a change logs nothing)
            IncomeAuditService::record($id, $added ? 'Added' : 'Edited', $userId, $before);

            return $id;
        });
    }

    /** Delete a document and its lines, logged as Deleted for $userId (the signed-in user when null). */
    public static function delete(int $id, ?int $userId = null): void
    {
        $userId ??= Legacy::userId();
        DB::transaction(function () use ($id, $userId): void {
            $before = IncomeAuditService::captureState($id);
            DB::table(self::LINES_TABLE)->where('income_id', $id)->delete();
            DB::table(self::MAIN_TABLE)->where('id', $id)->delete();
            IncomeAuditService::record($id, 'Deleted', $userId, $before);
        });
    }

    public static function find(int $id): ?object
    {
        return DB::table(self::MAIN_TABLE)->where('id', $id)->first();
    }

    /** @return Collection<int, object> the lines of a document, in entry order */
    public static function lines(int $id): Collection
    {
        return DB::table(self::LINES_TABLE)->where('income_id', $id)->orderBy('id')->get();
    }

    /** A document that carries VAT is a tax document (Tax Invoice / Tax Credit Note). */
    public static function isTaxDocument(object $document): bool
    {
        return round((float) ($document->vat ?? 0), 2) > 0;
    }

    /** The printed title: Tax Invoice / Tax Credit Note with VAT, else Income Debit Note / Income Credit Note. */
    public static function title(object $document): string
    {
        $credit = self::isCredit($document->direction ?? null);
        if (self::isTaxDocument($document)) {
            return $credit ? 'Tax Credit Note' : 'Tax Invoice';
        }

        return $credit ? 'Income Credit Note' : 'Income Debit Note';
    }

    /** The Arabic of title(). */
    public static function arabicTitle(object $document): string
    {
        $credit = self::isCredit($document->direction ?? null);
        if (self::isTaxDocument($document)) {
            return $credit ? 'إشعار دائن ضريبي' : 'فاتورة ضريبية';
        }

        return $credit ? 'إشعار دائن' : 'إشعار مدين';
    }

    /**
     * Everything the print sheet (print/partials/income-sheet) draws, from the stored rows only, so the
     * Classic /incomeprint and the panel's /admin/print/income/{id} print the same.
     *
     * @return array<string, mixed>
     */
    public static function sheet(object $document): array
    {
        $config = app(SiteConfig::class);
        $branch = DB::table('tbl_branch')->where('id', (int) $document->branch)->first();
        $party = DB::table('tbl_party')->where('id', (int) $document->party)->first();
        $currency = (string) fetchcurrencyabb($document->currency);
        $base = (string) (DB::table('tbl_currency')->where('primary_currency', 1)->value('currency_abbreviation') ?: 'AED');
        $rate = (float) $document->exchangerate > 0 ? (float) $document->exchangerate : 1.0;
        $foreign = $currency !== '' && $currency !== $base;
        $accuracy = (int) cfg('amount_accuracy', 2);
        $accounts = DB::table('tbl_account')->whereIn('id', self::lines((int) $document->id)->pluck('account'))->get()->keyBy('id');

        $lines = self::lines((int) $document->id)->map(function (object $line) use ($accounts): array {
            $account = $accounts[(int) $line->account] ?? null;

            return [
                'account' => $account ? AccountCodes::label($account->code ?? null, $account->name) : '-',
                'memo' => (string) $line->memo,
                'subtotal' => (float) $line->subtotal,
                'code' => (string) $line->vat_code,
                'rate' => (float) $line->vat_rate,
                'vat' => (float) $line->vat,
                'total' => (float) $line->total,
            ];
        })->all();

        $country = (string) ($party->country ?? Countries::UAE);

        return [
            'document' => $document,
            'number' => self::number($document->id),
            'title' => self::title($document),
            'arabic' => self::arabicTitle($document),
            'credit' => self::isCredit($document->direction ?? null),
            'tax' => self::isTaxDocument($document),
            'direction' => self::label($document->direction ?? null),
            'company' => [
                'name' => (string) $config->get('company_name'),
                'name_ar' => (string) $config->get('company_name_ar'),
                'address' => trim(implode(', ', array_filter([
                    (string) $config->get('company_address') !== '' ? (string) $config->get('company_address') : (string) ($branch->address ?? ''),
                    Emirates::name(Emirates::forBranch((int) $document->branch)),
                ]))),
                'trn' => trim((string) $config->get('trn')),
                'logo' => cfg('widelogopicid') && is_file(public_path('assets/logo/'.cfg('widelogopicid').'.png')) ? asset('assets/logo/'.cfg('widelogopicid').'.png') : null,
            ],
            'branch' => $branch,
            'branchName' => (string) fetchbranchname($document->branch),
            'party' => [
                'name' => (string) ($party->party_name ?? ''),
                'address' => trim(implode(', ', array_filter([
                    (string) ($party->address ?? ''),
                    (string) ($party->city ?? ''),
                    Countries::isUae($country) ? Emirates::name($party->emirate ?? '') : Countries::name($country),
                ]))),
                'phone' => trim((string) ($party->contact_number ?? '')),
                'email' => trim((string) ($party->email ?? '')),
                'trn' => trim((string) ($party->trn ?? '')),
                'trn_label' => Countries::isUae($country) ? 'TRN' : 'Tax No.',
            ],
            'currency' => $currency,
            'baseCurrency' => $base,
            'foreign' => $foreign,
            'rate' => $rate,
            'rateText' => number_format($rate, (int) cfg('exchange_rate_accuracy', 4)),
            'accuracy' => $accuracy,
            'lines' => $lines,
            'subtotal' => (float) $document->subtotal,
            'vat' => (float) $document->vat,
            'total' => (float) $document->total,
            'vatBase' => round((float) $document->vat * $rate, 2),
            'totalBase' => round((float) $document->total * $rate, $accuracy),
            'words' => ucfirst((string) PrintLocale::spellout()->format(round((float) $document->total, $accuracy))).' '.$currency,
            'creator' => (string) fetchusername($document->creator),
            'stamp' => self::stampUrl((int) $document->branch),
        ];
    }

    /** The stamp uploaded in Settings > General, else the legacy per-branch stamp file, or null when there is none. */
    private static function stampUrl(int $branch): ?string
    {
        $uploaded = cfg('stamppicid');
        if (! empty($uploaded) && is_file(public_path('assets/logo/'.$uploaded.'.png'))) {
            return stampurl('');
        }
        $legacy = match (true) {
            $branch === 1 => 'logo',
            in_array($branch, [2, 3, 4], true) => 'logo1',
            default => '',
        };

        return $legacy !== '' && is_file(public_path('assets/'.$legacy.'.png')) ? stampurl($legacy) : null;
    }
}
