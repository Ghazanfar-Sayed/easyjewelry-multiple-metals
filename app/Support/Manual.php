<?php

namespace App\Support;

use App\Services\FafExportService;
use App\Services\Reports\ReportCatalog;
use App\Services\VatReturnService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;

/**
 * The user manual and the auditor guide (FTA plan F23; the FTA asks for both with an application).
 *
 * The text is Markdown in resources/docs: manual/NN-slug.md (one chapter each, in file order; the first
 * "# " line is its title) and auditor-guide.md. Shown in both UIs — classic /help, /help/{chapter},
 * /help/print (every chapter, for printing), /help/auditor; the panel's Help page — and every page has a
 * "?" link to its chapter (PAGES).
 *
 * The facts that come from the software are not typed into the text but filled in when it is shown, so
 * they cannot drift: {{version}}, {{vendor}}, {{tax_codes}} (tbl_vat_code), {{vat_boxes}} (the VAT 201
 * boxes and the code → box map of VatReturnService), {{gl_sources}}, {{faf_fields}} (FafExportService),
 * {{password_rules}} (PasswordPolicy), {{amount_accuracy}}, {{exchange_rate_accuracy}}.
 */
class Manual
{
    public const DIR = 'docs/manual';

    public const AUDITOR = 'docs/auditor-guide.md';

    /**
     * Which chapter (and section) explains a page: classic path or panel slug => 'chapter#anchor'.
     * A page not listed links to the manual's contents.
     */
    public const PAGES = [
        'generalset' => 'company-and-tax-setup#company-and-tax-details',
        'admin/general-settings' => 'company-and-tax-setup#company-and-tax-details',
        'viewbranches' => 'company-and-tax-setup#branches',
        'admin/branches' => 'company-and-tax-setup#branches',
        'viewparties' => 'parties#tax-details-of-a-party',
        'admin/parties' => 'parties#tax-details-of-a-party',
        'viewvatcodes' => 'tax-codes',
        'admin/vat-codes' => 'tax-codes',
        'createinvoice' => 'sales-invoices', 'createinvoice1' => 'sales-invoices', 'createinvoice2' => 'sales-invoices',
        'createinvoicewholesale' => 'sales-invoices', 'editinvoice' => 'sales-invoices', 'viewinvoices' => 'sales-invoices',
        'admin/invoices' => 'sales-invoices',
        'enterbill' => 'purchases-and-imports', 'enterbill1' => 'purchases-and-imports', 'enterbillwholesale' => 'purchases-and-imports',
        'viewbills' => 'purchases-and-imports', 'admin/bills' => 'purchases-and-imports',
        'entersalesreturn' => 'returns-credit-and-debit-notes', 'viewsalesreturns' => 'returns-credit-and-debit-notes',
        'enterpurchasereturn' => 'returns-credit-and-debit-notes', 'viewpurchasereturns' => 'returns-credit-and-debit-notes',
        'admin/sales-returns' => 'returns-credit-and-debit-notes', 'admin/purchase-returns' => 'returns-credit-and-debit-notes',
        'debitnote' => 'returns-credit-and-debit-notes#sales-debit-note--tax-debit-note', 'debitnoteprint' => 'returns-credit-and-debit-notes#sales-debit-note--tax-debit-note',
        'voideddocuments' => 'voiding-a-document', 'admin/reports/voided-documents' => 'voiding-a-document',
        'vatreport' => 'vat-reports-and-the-vat-return', 'vatreturn' => 'vat-reports-and-the-vat-return#the-vat-return',
        'admin/reports/vat-return' => 'vat-reports-and-the-vat-return#the-vat-return',
        'generalledger' => 'general-ledger-and-fta-audit-file#general-ledger', 'admin/reports/general-ledger' => 'general-ledger-and-fta-audit-file#general-ledger',
        'accountcodes' => 'general-ledger-and-fta-audit-file#account-numbers', 'admin/account-codes' => 'general-ledger-and-fta-audit-file#account-numbers',
        'ftaauditfile' => 'general-ledger-and-fta-audit-file#fta-audit-file', 'admin/reports/fta-audit-file' => 'general-ledger-and-fta-audit-file#fta-audit-file',
        'auditlog' => 'audit-logs', 'admin/audit-log' => 'audit-logs',
        'systemauditlog' => 'audit-logs#system-audit-log', 'admin/system-audit-log' => 'audit-logs#system-audit-log',
        'viewusers' => 'users-and-passwords', 'admin/users' => 'users-and-passwords', 'changepassword' => 'users-and-passwords#changing-your-password',
        'admin/profile' => 'users-and-passwords#changing-your-password',
        'systemalerts' => 'system-alerts', 'admin/system-alerts' => 'system-alerts',
        'reportschedules' => 'scheduled-reports', 'admin/report-schedules' => 'scheduled-reports',
        'generalbac' => 'backups', 'admin/backup-settings' => 'backups',
    ];

    /** @return array<string, string> slug => title, in reading order */
    public static function chapters(): array
    {
        $out = [];
        foreach (glob(resource_path(self::DIR.'/*.md')) ?: [] as $file) {
            $slug = preg_replace('/^\d+-/', '', basename($file, '.md'));
            $out[$slug] = self::title((string) file_get_contents($file)) ?? $slug;
        }

        return $out;
    }

    /** The chapter as HTML, or null when there is none. */
    public static function chapter(string $slug): ?string
    {
        foreach (glob(resource_path(self::DIR.'/*.md')) ?: [] as $file) {
            if (preg_replace('/^\d+-/', '', basename($file, '.md')) === $slug) {
                return self::render((string) file_get_contents($file));
            }
        }

        return null;
    }

    /** Every chapter, one after the other (the printable manual of /help/print and /admin/print/help). */
    public static function wholeManual(): string
    {
        $html = '';
        foreach (array_keys(self::chapters()) as $slug) {
            $html .= '<section class="manual-chapter">'.self::chapter($slug).'</section>';
        }

        return $html;
    }

    public static function auditorGuide(): string
    {
        return self::render((string) @file_get_contents(resource_path(self::AUDITOR)));
    }

    /** The chapter link of a page (its path without the leading slash), else the contents. */
    public static function linkFor(string $path, string $base = '/help'): string
    {
        $path = trim($path, '/');
        $target = self::PAGES[$path] ?? (self::PAGES[preg_replace('#/(create|\d+(/edit)?)$#', '', $path)] ?? null);
        if ($target === null) {
            return url($base);
        }
        [$chapter, $anchor] = array_pad(explode('#', $target, 2), 2, null);

        return url($base.'/'.$chapter).($anchor ? '#'.$anchor : '');
    }

    public static function title(string $markdown): ?string
    {
        return preg_match('/^#\s+(.+)$/m', $markdown, $m) ? trim($m[1]) : null;
    }

    // ------------------------------------------------------------------ rendering

    public static function render(string $markdown): string
    {
        $markdown = strtr($markdown, self::facts());

        return Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'heading_permalink' => ['apply_id_to_heading' => true, 'insert' => 'none', 'id_prefix' => '', 'fragment_prefix' => ''],
        ], [new HeadingPermalinkExtension]);
    }

    /** @return array<string, string> placeholder => Markdown */
    private static function facts(): array
    {
        return [
            '{{version}}' => SoftwareIdentity::productVersion(),
            '{{vendor}}' => SoftwareIdentity::vendorName() ?: '(vendor name not set: FTA_VENDOR_NAME)',
            '{{amount_accuracy}}' => (string) (int) cfg('amount_accuracy'),
            '{{exchange_rate_accuracy}}' => (string) (int) cfg('exchange_rate_accuracy', 4),
            '{{password_rules}}' => PasswordPolicy::describe(),
            '{{tax_codes}}' => self::taxCodes(),
            '{{vat_boxes}}' => self::vatBoxes(),
            '{{gl_sources}}' => self::glSources(),
            '{{faf_fields}}' => self::fafFields(),
            '{{scheduled_reports}}' => implode("\n", array_map(fn (string $label) => '- '.$label, ReportCatalog::REPORTS)),
        ];
    }

    private static function table(array $head, array $rows): string
    {
        $cell = fn ($v) => str_replace(['|', "\n"], ['\|', ' '], (string) $v);
        $lines = ['| '.implode(' | ', array_map($cell, $head)).' |', '|'.str_repeat(' --- |', count($head))];
        foreach ($rows as $row) {
            $lines[] = '| '.implode(' | ', array_map($cell, $row)).' |';
        }

        return implode("\n", $lines);
    }

    private static function taxCodes(): string
    {
        $kinds = ['item' => 'set on an item', 'rule' => 'chosen by the software (party / document)', 'adjustment' => 'adjustment of an earlier return'];
        $rows = DB::table('tbl_vat_code')->orderBy('id')->get(['code', 'name', 'rate', 'kind'])
            ->map(fn ($c) => [$c->code, $c->name, rtrim(rtrim(number_format((float) $c->rate, 2), '0'), '.').' %', $kinds[$c->kind ?? 'item'] ?? (string) $c->kind])
            ->all();

        return self::table(['Code', 'Name', 'Rate', 'How it is used'], $rows);
    }

    private static function vatBoxes(): string
    {
        $where = [];
        foreach (VatReturnService::BOX as $side => $map) {
            foreach ($map as $code => $box) {
                if ($box !== null) {
                    $where[$box === 'emirate' ? '1a–1g' : ($box === 'rc' ? '3 / 10' : $box)][] = ($side === 'sale' ? 'sales ' : 'purchases ').$code;
                }
            }
        }
        $where['6'][] = 'bills with a customs declaration (their import VAT)';
        $where['10'][] = 'the import VAT of box 6';
        $where['9'][] = 'expense lines with recoverable VAT';
        foreach (VatReturnService::MANUAL as $box) {
            $where[$box][] = 'entered by hand';
        }

        $rows = [];
        foreach (VatReturnService::BOXES as $box => [$label]) {
            $sources = $where[$box] ?? [];
            if (preg_match('/^1[a-g]$/', $box)) {
                $sources = array_merge($where['1a–1g'] ?? [], ['by the emirate of the selling branch']);
            } elseif ($box === '3' || $box === '10') {
                $sources = array_merge($sources, $where['3 / 10'] ?? []);
            }
            $rows[] = [$box, $label, implode('; ', $sources) ?: ($box === '8' || $box === '11' ? 'total of the boxes above' : '—')];
        }

        return self::table(['Box', 'Return line', 'Filled from'], $rows);
    }

    private static function glSources(): string
    {
        // TrialBalanceService::ledger(): the document's label in capitals, letters only, then its number
        return self::table(['Source type', 'Document', 'Transaction ID'], [
            ['AR', 'Invoice', 'INVOICE-n'], ['AR - Cancel', 'Credit note (sales return)', 'CREDITNOTE-n'],
            ['AP', 'Bill', 'BILL-n'], ['AP - Cancel', 'Debit note (purchase return)', 'DEBITNOTE-n'],
            ['Cash Book', 'Payment / receipt', 'PAYMENTRECEIPT-n'], ['Cash Disbursement', 'Cheque (expense), paid (every Payment term but Credit)', 'CHEQUE-n'],
            ['Cash Book / Cash Disbursement', 'Post dated cheque issued (Payment terms / Method PDC), on its cheque date: the bank pays it', 'POSTDATEDPAYMENT-n, POSTDATEDCHEQUE-n'],
            ['AP', 'Cheque (expense), Payment terms Credit', 'CHEQUE-n'],
            ['General Journal', 'Journal', 'JOURNAL-n'], ['Bank Transfer', 'Bank transfer', 'BANKTRANSFER-n'],
            ['Metal Fixing', 'Fixing', 'FIXING-n'], ['Position / Position Close', 'Metal position opened / closed', 'POSITION-n'],
            ['Loan / Loan Repayment', 'Loan, repayment', 'LOAN-n'],
            ['Opening', 'Account, party or metal opening', 'ACCOUNTOPENING-n, PARTYOPENING-n, METALOPENING-n'],
        ]);
    }

    private static function fafFields(): string
    {
        $rows = [];
        foreach (['CompInfo' => FafExportService::COMPANY, 'PurcData' => FafExportService::PURCHASE, 'SuppData' => FafExportService::SUPPLY, 'GLData' => FafExportService::LEDGER] as $table => $fields) {
            foreach ($fields as $field => $rule) {
                $rows[] = [$table, $field, match ($rule) {
                    'date' => 'date DD-MM-YYYY (empty: 31-12-9999)',
                    'amount' => 'amount, 2 decimals (empty: 0.00)',
                    'long' => 'whole number (empty: 0)',
                    default => 'text, up to '.$rule.' characters, no commas',
                }];
            }
        }

        return self::table(['Table', 'Field', 'Format'], $rows);
    }
}
