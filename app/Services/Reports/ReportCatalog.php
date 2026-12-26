<?php

namespace App\Services\Reports;

use App\Services\AuditTrail;
use App\Services\ChangeLog;
use App\Services\FifoProfitService;
use App\Services\MetalLedgerService;
use App\Services\TrialBalanceService;
use App\Services\VatRegisterService;
use App\Services\VatReturnService;
use App\Support\VoidRegister;
use InvalidArgumentException;

/**
 * The reports that can be scheduled or downloaded as a file (FTA plan F22): each is built from the same
 * service its page uses, as sheets of rows — App\Services\Reports\ReportFile writes them as .xlsx or .csv.
 *
 * @phpstan-type Sheet array{title: string, headers: list<string>, rows: list<list<mixed>>}
 */
class ReportCatalog
{
    /** key => label */
    public const REPORTS = [
        'vat_registers' => 'VAT registers (sales, returns, purchases, expenses, VAT paid / received)',
        'vat_return' => 'VAT return (VAT 201 boxes)',
        'trial_balance' => 'Trial balance',
        'general_ledger' => 'General ledger',
        'metal_ledger' => 'Metal ledger (a sheet per metal)',
        'gross_profit' => 'Gross profit (FIFO)',
        'voided_documents' => 'Voided documents',
        'audit_log' => 'Audit log (documents)',
        'system_audit_log' => 'System audit log',
    ];

    public static function label(string $report): string
    {
        return self::REPORTS[$report] ?? $report;
    }

    /**
     * The report as sheets.
     *
     * @return list<array{title: string, headers: list<string>, rows: list<list<mixed>>}>
     */
    public function build(string $report, string $from, string $to, ?int $branch = null): array
    {
        return match ($report) {
            'vat_registers' => $this->vatRegisters($from, $to, $branch),
            'vat_return' => $this->vatReturn($from, $to),
            'trial_balance' => $this->trialBalance($from, $to, $branch),
            'general_ledger' => $this->generalLedger($from, $to, $branch),
            'metal_ledger' => $this->metalLedger($from, $to, $branch),
            'gross_profit' => $this->grossProfit($from, $to, $branch),
            'voided_documents' => $this->voided($from, $to, $branch),
            'audit_log' => $this->auditLog($from, $to),
            'system_audit_log' => $this->systemAuditLog($from, $to),
            default => throw new InvalidArgumentException('Unknown report '.$report),
        };
    }

    private function vatRegisters(string $from, string $to, ?int $branch): array
    {
        $service = app(VatRegisterService::class);
        $sheets = [];
        foreach (VatRegisterService::REGISTERS as $key => $meta) {
            $columns = ['date' => 'Date', 'document' => 'Document'] + ($meta['text'] ?? []) + ($meta['figures'] ?? []);
            $report = $service->report($key, $from, $to, $branch);
            $rows = [];
            foreach ($report['rows'] as $row) {
                $row = (array) $row;
                $rows[] = array_map(fn ($k) => $this->cell($row[$k] ?? ''), array_keys($columns));
            }
            $totals = [];
            foreach (array_keys($columns) as $k) {
                $totals[] = isset($meta['figures'][$k]) ? round(array_sum(array_map(fn ($r) => (float) (((array) $r)[$k] ?? 0), $report['rows'])), 2) : '';
            }
            $totals[0] = 'Total';
            $rows[] = $totals;
            $sheets[] = ['title' => $meta['title'], 'headers' => array_values($columns), 'rows' => $rows];
        }

        return $sheets;
    }

    private function vatReturn(string $from, string $to): array
    {
        $service = app(VatReturnService::class);
        $return = $service->compute($from, $to, $service->manual($from, $to));
        $rows = [];
        foreach (VatReturnService::BOXES as $box => [$label]) {
            $b = $return['boxes'][$box] ?? ['amount' => 0, 'vat' => 0, 'adjustment' => 0];
            $rows[] = [$box, $label, $b['amount'], $b['vat'], $b['adjustment']];
        }
        $rows[] = ['12', 'Total value of due tax for the period', '', $return['due'], ''];
        $rows[] = ['13', 'Total value of recoverable tax for the period', '', $return['recoverable'], ''];
        $rows[] = ['14', 'Payable tax for the period (negative: refundable)', '', $return['net'], ''];
        $status = VatReturnService::isFiled($to) ? 'Filed' : 'Not filed';

        return [['title' => 'VAT return ('.$status.')', 'headers' => ['Box', 'Description', 'Amount (AED)', 'VAT (AED)', 'Adjustment (AED)'], 'rows' => $rows]];
    }

    private function trialBalance(string $from, string $to, ?int $branch): array
    {
        $tb = app(TrialBalanceService::class)->build($from, $to, $branch);
        $rows = array_map(fn ($r) => [$this->cell($r['code'] ?? ''), $this->cell($r['label'] ?? ''), $this->cell($r['note'] ?? ''), $r['debit'] ?? '', $r['credit'] ?? ''], $tb['rows']);
        $rows[] = ['', 'Total', '', $tb['debit'], $tb['credit']];

        return [['title' => 'Trial balance', 'headers' => ['Account No.', 'Account', 'Note', 'Debit', 'Credit'], 'rows' => $rows]];
    }

    private function generalLedger(string $from, string $to, ?int $branch): array
    {
        $ledger = app(TrialBalanceService::class)->ledger($from, $to, $branch);
        $rows = [];
        foreach ($ledger['accounts'] as $account) {
            $rows[] = [$account['id'], $account['name'], '', 'Opening balance', '', '', '', '', $account['opening']];
            foreach ($account['lines'] as $l) {
                $rows[] = [$account['id'], $account['name'], $l['date'], $this->cell($l['description']), $this->cell($l['name']), $l['transaction_id'], $l['source_type'], $l['debit'], $l['credit'], $l['balance']];
            }
        }
        $rows[] = ['Total', '', '', '', '', '', '', $ledger['debit'], $ledger['credit'], ''];

        return [['title' => 'General ledger', 'headers' => ['Account ID', 'Account', 'Date', 'Description', 'Name', 'Transaction', 'Source type', 'Debit', 'Credit', 'Balance'], 'rows' => $rows]];
    }

    /**
     * The Trial Balance's metal sheets (MetalLedgerService): one sheet per metal the branch trades
     * (every metal without a branch), grams of different metals never on the same sheet. Each lists
     * the physical metal and the parties' metal account, In / Out / running balance in pure grams,
     * the balance brought forward from before the period, and the totals and closing balances.
     */
    private function metalLedger(string $from, string $to, ?int $branch): array
    {
        $service = app(MetalLedgerService::class);
        $accuracy = (int) cfg('weight_accuracy');
        $g = fn (mixed $value) => $value === null || $value === '' ? '' : round((float) $value, $accuracy);
        $sheets = [];

        foreach (MetalLedgerService::sheets($branch) as [$label, $metal]) {
            if ($metal === null) {
                continue;
            }

            $ledger = $service->build($metal, $from, $to, $branch);
            // two more columns only where a purchase has a difference of purity (App\Support\PurityDifference)
            $purity = fn (mixed ...$cells): array => $ledger['purity_difference']['shown'] ? $cells : [];
            $bf = $ledger['brought_forward_balance'] ?? ['physical' => 0.0, 'party' => 0.0];
            $broughtForward = ['', 'Brought forward', '', '', '', '', '', '', $g($bf['physical']), '', '', $g($bf['party']), ...$purity('', $g($ledger['purity_difference']['brought_forward_balance']))];
            $rows = [];

            foreach ($ledger['rows'] as $row) {
                // the openings lead; the balance brought forward comes right after them
                if ($broughtForward !== null && $row['kind'] !== 'opening') {
                    $rows[] = $broughtForward;
                    $broughtForward = null;
                }
                $rows[] = [
                    $row['date'] ?? 'Opening', $this->cell($row['type']), $row['kind'] === 'opening' ? '' : $row['id'], $this->cell($row['reference']), $this->cell($row['party_name']), $this->cell($row['note']),
                    $g($row['physical_in']), $g($row['physical_out']), $g($row['physical_balance']),
                    $g($row['party_in']), $g($row['party_out']), $g($row['party_balance']),
                    ...$purity($g($row['purity']), $g($row['purity_balance'])),
                ];
            }
            if ($broughtForward !== null) {
                $rows[] = $broughtForward;
            }

            $t = $ledger['totals'];
            $rows[] = ['', 'Total', '', '', '', '', $g($t['physical_in']), $g($t['physical_out']), $g($ledger['closing']['physical']), $g($t['party_in']), $g($t['party_out']), $g($ledger['closing']['party']), ...$purity($g($ledger['purity_difference']['total']), $g($ledger['purity_difference']['closing']))];

            $sheets[] = [
                'title' => $label.' ledger',
                'headers' => ['Date', 'Type', 'No.', 'Reference', 'Party', 'Note', 'Metal in (g)', 'Metal out (g)', 'Metal balance (g)', 'Party in (g)', 'Party out (g)', 'Party balance (g)', ...$purity('Purity difference (g)', 'Purity difference balance (g)')],
                'rows' => $rows,
            ];
        }

        return $sheets;
    }

    private function grossProfit(string $from, string $to, ?int $branch): array
    {
        $p = app(FifoProfitService::class)->summary($from, $to, $branch);
        $rows = [];
        foreach (['sales' => 'Sales', 'returns' => 'Returns', 'net_sales' => 'Net sales', 'cogs' => 'Cost of goods sold (FIFO)', 'gross_profit' => 'Gross profit', 'margin' => 'Margin %'] as $key => $label) {
            $rows[] = [$label, is_numeric($p[$key] ?? null) ? round((float) $p[$key], 2) : $this->cell($p[$key] ?? '')];
        }

        return [['title' => 'Gross profit', 'headers' => ['', 'Amount'], 'rows' => $rows]];
    }

    private function voided(string $from, string $to, ?int $branch): array
    {
        $rows = array_map(fn ($v) => [$v->voided_at, VoidRegister::label($v->kind), $v->number, $v->document_date, $v->party_name, (float) $v->total, (float) $v->vat, $v->reason, $v->username ?? $v->voided_by],
            VoidRegister::list($from, $to, $branch, VoidRegister::documentKinds()));

        return [['title' => 'Voided documents', 'headers' => ['Voided', 'Document', 'Number', 'Date', 'Party', 'Total', 'VAT', 'Reason', 'By'], 'rows' => $rows]];
    }

    private function auditLog(string $from, string $to): array
    {
        $rows = [];
        foreach (AuditTrail::query($from, $to)->limit(20000)->get() as $row) {
            $p = AuditTrail::present($row);
            $rows[] = [$row->event_at, $p['user'], $p['event'], $p['date'], $p['name'], $p['ref'], $p['amount'], $p['summary']];
        }

        return [['title' => 'Audit log', 'headers' => ['Time', 'User', 'Event', 'Document date', 'Name', 'Reference', 'Amount', 'Changes'], 'rows' => $rows]];
    }

    private function systemAuditLog(string $from, string $to): array
    {
        $rows = array_map(fn ($r) => [$r->event_at, $r->username ?? ($r->user_id ?: 'system'), $r->area, $r->action, $r->label, $r->summary, $r->ip],
            ChangeLog::query($from, $to)->limit(20000)->get()->all());

        return [['title' => 'System audit log', 'headers' => ['Time', 'User', 'Area', 'Action', 'Record', 'Changes', 'IP'], 'rows' => $rows]];
    }

    /** A cell from a value that may hold HTML (the pages' labels). */
    private function cell(mixed $value): mixed
    {
        return is_string($value) ? trim(html_entity_decode(strip_tags($value), ENT_QUOTES)) : $value;
    }
}
