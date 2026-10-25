<?php

namespace App\Services\GoldLedger\Reports;

use App\Services\GoldLedger\GoldLedger;
use App\Services\GoldLedger\VerifyService;
use App\Support\GoldLedger\ExceptionKind;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;

/**
 * Ledger Reconciliation & Exceptions (admin): the state of the ledger (live or not, the last
 * rebuild), what ej:ledger-verify would say, and the exceptions recorded for review — the list
 * to work through before go-live.
 */
final class LedgerReconciliationService
{
    public function __construct(private readonly VerifyService $verify) {}

    public function summary(?string $kind = null, bool $withVerify = true): array
    {
        $exceptions = DB::table('tbl_ledger_exception')->where('status', Ledger::ACTIVE)
            ->when($kind !== null && $kind !== '', fn ($q) => $q->where('kind', $kind))
            ->orderByDesc('id')->limit(1000)->get()
            ->map(fn ($e) => [
                'id' => (int) $e->id,
                'kind' => (string) $e->kind,
                'kind_label' => ExceptionKind::label((string) $e->kind),
                'reference' => $e->source_type !== '' ? SourceType::reference((string) $e->source_type, (int) $e->source_id) : '',
                'source_type' => (string) $e->source_type,
                'source_id' => (int) $e->source_id,
                'message' => (string) $e->message,
                'created_at' => (string) $e->created_at,
            ])->all();

        $counts = DB::table('tbl_ledger_exception')->where('status', Ledger::ACTIVE)->groupBy('kind')
            ->selectRaw('kind, count(*) as c')->pluck('c', 'kind')->map(fn ($c) => (int) $c)->all();

        return [
            'live' => GoldLedger::enforcing(),
            'runs' => DB::table('tbl_ledger_run')->orderByDesc('id')->limit(10)->get()->all(),
            'counts' => $counts,
            'exceptions' => $exceptions,
            'verify' => $withVerify ? $this->verify->verify(false, false) : null,
        ];
    }
}
