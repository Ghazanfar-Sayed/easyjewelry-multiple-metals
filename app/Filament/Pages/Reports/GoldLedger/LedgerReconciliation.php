<?php

namespace App\Filament\Pages\Reports\GoldLedger;

use App\Services\GoldLedger\Reports\LedgerReconciliationService;
use App\Services\GoldLedger\VerifyService;
use App\Support\GoldLedger\ExceptionKind;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * "Gold Ledger > Ledger Reconciliation" (admins only) — port-era page (no legacy file, README
 * "Gold ledger", go-live checklist): the state of the ledger (live or soft mode, the last runs of
 * tbl_ledger_run), the items the rebuild and the perpetual posting recorded for review
 * (tbl_ledger_exception) and, on demand, what `ej:ledger-verify` would say
 * (App\Services\GoldLedger\Reports\LedgerReconciliationService).
 *
 * Verification re-plans every document, which can be slow on a big database, so it only runs from
 * the "Run verification" header action and its (formatted) result is kept on the page until the
 * next run. It is read-only: stale documents are reported, never reposted (`ej:ledger-verify
 * --repair` does that).
 */
class LedgerReconciliation extends GoldLedgerPage
{
    protected static ?string $navigationLabel = 'Ledger Reconciliation';

    protected static ?string $title = 'Ledger Reconciliation';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'reports/ledger-reconciliation';

    private const RUN_KINDS = [Ledger::RUN_REBUILD => 'Rebuild', Ledger::RUN_GOLIVE => 'Go-live'];

    private const RUN_STATUSES = [Ledger::RUN_RUNNING => 'Running', Ledger::RUN_DONE => 'Done', Ledger::RUN_FAILED => 'Failed'];

    /** The last "Run verification" result, formatted for display (null until it is run). */
    public ?array $verification = null;

    /** The P&L audience, and an admin (role 1, the super admin) on top of it. */
    public static function canAccess(): bool
    {
        return parent::canAccess() && Legacy::role() === 1;
    }

    public function getSubheading(): ?string
    {
        return 'The state of the gold ledger, the items recorded for review and, on demand, the verification of the ledger against the documents and the stock.';
    }

    protected function usesPeriod(): bool
    {
        return false;
    }

    protected function defaultFilters(): array
    {
        return [];
    }

    protected function filterComponents(): array
    {
        return [
            Select::make('kind')
                ->label('Kind')
                ->placeholder('All kinds')
                ->options(fn (): array => ExceptionKind::LABELS + $this->unknownKinds()),
        ];
    }

    /** Kinds present in the table that ExceptionKind does not name (kind => kind). */
    protected function unknownKinds(): array
    {
        $unknown = array_values(array_diff(array_keys($this->report()['counts_raw']), array_keys(ExceptionKind::LABELS)));

        return $unknown === [] ? [] : array_combine($unknown, $unknown);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('verify')
                ->label('Run verification')
                ->icon(Heroicon::OutlinedShieldCheck)
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Run the ledger verification')
                ->modalDescription('Re-plans every document and checks the ledger against the documents and the stock — this can take a while on a big database. '
                    .'Read-only: nothing is reposted (ej:ledger-verify --repair does that).')
                ->modalSubmitActionLabel('Run verification')
                ->action(function (): void {
                    $report = app(LedgerReconciliationService::class)->summary($this->filter('kind'), true)['verify'];
                    $this->verification = $this->formatVerification($report);

                    $notification = Notification::make()->title($this->verification['ok'] ? 'The ledger is consistent' : 'Verification found differences');
                    ($this->verification['ok'] ? $notification->success() : $notification->warning())->send();
                }),
            $this->printAction(),
        ];
    }

    /** @return array<string, mixed> the status, runs, counts and exception rows (no verification) */
    public function report(): array
    {
        return $this->cached(function (): array {
            $kind = is_string($this->filter('kind')) && $this->filter('kind') !== '' ? $this->filter('kind') : null;
            $summary = app(LedgerReconciliationService::class)->summary($kind, false);

            $users = DB::table('tbl_user')->whereIn('userid', array_map(fn ($run) => (int) $run->user_id, $summary['runs']))->pluck('username', 'userid');

            $counts = [];
            foreach (ExceptionKind::LABELS + array_fill_keys(array_keys($summary['counts']), null) as $key => $label) {
                $counts[] = [
                    'kind' => (string) $key,
                    'label' => ExceptionKind::label((string) $key),
                    'count' => (int) ($summary['counts'][$key] ?? 0),
                    'active' => $kind === (string) $key,
                ];
            }

            $rows = [];
            foreach ($summary['exceptions'] as $e) {
                $rows[(int) $e['id']] = [
                    'id' => (int) $e['id'],
                    'date' => $e['created_at'] !== '' ? date('d/m/Y H:i', strtotime($e['created_at'])) : '',
                    'kind' => $e['kind'],
                    'kind_label' => $e['kind_label'],
                    'reference' => $e['reference'],
                    'source_type' => $e['source_type'],
                    'source_id' => $e['source_id'],
                    'message' => $e['message'],
                ];
            }

            return [
                'live' => (bool) $summary['live'],
                'runs' => array_map(fn ($run) => [
                    'id' => (int) $run->id,
                    'kind' => self::RUN_KINDS[(int) $run->kind] ?? 'Run '.$run->kind,
                    'status' => self::RUN_STATUSES[(int) $run->status] ?? (string) $run->status,
                    'failed' => (int) $run->status === Ledger::RUN_FAILED,
                    'started' => $run->started_at ? date('d/m/Y H:i', strtotime((string) $run->started_at)) : '',
                    'finished' => $run->finished_at ? date('d/m/Y H:i', strtotime((string) $run->finished_at)) : '',
                    'documents' => number_format((int) ($run->documents ?? 0)),
                    'flagged' => number_format((int) ($run->exceptions ?? 0)),
                    'user' => (string) ($users[(int) $run->user_id] ?? ''),
                    'note' => (string) ($run->note ?? ''),
                ], $summary['runs']),
                'counts' => $counts,
                'counts_raw' => $summary['counts'],
                'total' => array_sum($summary['counts']),
                'listed' => count($rows),
                'rows' => $rows,
            ];
        });
    }

    /** VerifyService::verify() as display strings (the result is kept in a Livewire property). */
    protected function formatVerification(array $report): array
    {
        $items = DB::table('tbl_item')->whereIn('id', array_map(fn ($piece) => (int) $piece['item_id'], $report['pieces']))->pluck('item_code', 'id');

        return [
            'ok' => VerifyService::ok($report),
            'ran_at' => now()->format('d/m/Y H:i:s'),
            'stale' => array_map(fn (array $doc) => [
                'reference' => $doc['reference'],
                'url' => $this->documentUrl($doc['type'], (int) $doc['id']),
            ], $report['stale']),
            'layers' => array_map(fn (array $layer) => [
                'layer_id' => (int) $layer['layer_id'],
                'qty' => self::grams($layer['qty']),
                'used' => self::grams($layer['used']),
                'remaining' => self::grams($layer['remaining']),
            ], $report['layers']),
            'pieces' => array_map(fn (array $piece) => [
                'barcode' => (string) $piece['barcode'],
                'item_code' => (string) ($items[(int) $piece['item_id']] ?? '#'.$piece['item_id']),
            ], $report['pieces']),
            'metals' => array_map(fn (array $row) => [
                'metal' => $row['metal'],
                'physical' => self::grams($row['physical']),
                'priced' => self::grams($row['priced']),
                'uncovered' => self::grams($row['uncovered']),
                'obligations' => self::grams($row['obligations']),
                'party_openings' => self::grams($row['party_openings']),
                'exchanges' => self::grams($row['exchanges']),
                'revaluations' => self::grams($row['revaluations']),
                'expected' => self::grams($row['expected']),
                'unexplained' => self::grams($row['unexplained']),
                'tone' => self::tone($row['unexplained']),
            ], $report['metals']),
        ];
    }

    protected function blocksView(): string
    {
        return 'ledger-reconciliation';
    }

    protected function blocks(): array
    {
        return $this->report() + ['verification' => $this->verification];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Items to review')
            ->description(fn (): string => $this->report()['listed'] < $this->report()['total'] && blank($this->filter('kind'))
                ? 'The latest 1,000 of '.number_format($this->report()['total']).', newest first.'
                : 'Newest first.')
            ->records(fn ($page, $recordsPerPage) => $this->paginateRows($this->report()['rows'], $page, $recordsPerPage))
            ->paginated(self::PAGE_OPTIONS)
            ->defaultPaginationPageOption(self::DEFAULT_PAGE_OPTION)
            ->striped()
            ->emptyStateHeading('Nothing to review')
            ->columns([
                TextColumn::make('date')->label('Recorded'),
                TextColumn::make('kind_label')->label('Kind')->badge()->color('warning'),
                TextColumn::make('reference')
                    ->label('Reference')
                    ->weight('bold')
                    ->url(fn (array $record): ?string => SourceType::exists($record['source_type']) ? $this->documentUrl($record['source_type'], $record['source_id']) : null, shouldOpenInNewTab: true)
                    ->color(fn (array $record): ?string => SourceType::exists($record['source_type']) && $this->documentUrl($record['source_type'], $record['source_id']) ? 'primary' : null),
                TextColumn::make('message')->label('Message')->wrap(),
            ]);
    }
}
