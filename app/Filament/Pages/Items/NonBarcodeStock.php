<?php

namespace App\Filament\Pages\Items;

use App\Filament\Pages\Reports\ReportPage;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Pages\Support\PaginatesArrayRecords;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PurityDifference;
use App\Support\VoidedDocument;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/**
 * Filament replacement for viewnonbarcodes.php (ViewnonbarcodesController) —
 * "Metal Non-Barcodeables": the in/out movement ledger of one non-barcodeable
 * item, opened from the View action of the Items list (?id=<item>&branch=).
 *
 * Legacy rules reproduced 1:1 (see ViewnonbarcodesController::index):
 *  - eleven sources: purchases, openings, sales returns, exchanges (type 2) and
 *    metal transactions (to_party = 0, type 2) as In, purchase returns, exchanges
 *    (type 1), invoices and metal transactions (type 1) as Out, plus metal
 *    transfers counted In on to_branch and Out on from_branch;
 *  - the branch sentinel: no ?branch= uses the session branch (and the
 *    from_branch / to_branch sentinels for transfers), ?branch=N pins all three;
 *  - the running balance is computed on the chronologically sorted list, then the
 *    rows are re-sorted so that the "impossible purity" rows float to the top
 *    (item code starting 21 and purity > 0.880, 22 > 0.920, 18 > 0.750) and the
 *    rest stays newest first; those rows are highlighted;
 *  - the footer prints total quantity / g.weight / p.weight (in minus out) and the
 *    separate credit and debit sums.
 */
class NonBarcodeStock extends ReportPage
{
    use PaginatesArrayRecords;
    use PrintsReport;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Metal Non-Barcodeables';

    protected static ?string $slug = 'items/non-barcode-stock';

    protected string $view = 'filament.pages.items.non-barcode-stock';

    /** ?id= of the legacy page. */
    #[Url(as: 'id')]
    public ?int $recordId = null;

    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['viewnonbarcodes', 'viewitems']);
    }

    public function mount(): void
    {
        // legacy ?branch=N
        if (blank($this->filters) && request()->query('branch') !== null) {
            $this->filters = ['branch' => (int) request()->query('branch')];
        }

        parent::mount();
    }

    protected function filterComponents(): array
    {
        return [
            Select::make('branch')
                ->label('Branch')
                ->placeholder('Session branch')
                ->options(fn () => Legacy::visibleBranches()->pluck('name', 'id')->all()),
        ];
    }

    protected function extraPrintQuery(): array
    {
        return ['id' => $this->recordId];
    }

    public function item(): ?object
    {
        static $item = false;

        if ($item === false) {
            $item = DB::table('tbl_item')->where('id', (int) $this->recordId)->first();
        }

        return $item;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return (string) ($this->item()->item_code ?? '');
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    /** @return array{rows: array<int, array<string, mixed>>, totals: array<string, string>} */
    public function report(): array
    {
        return $this->report ??= self::build((int) $this->recordId, $this->filter('branch'));
    }

    /**
     * ViewnonbarcodesController::index().
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, string>}
     */
    public static function build(int $id, int|string|null $getbranch): array
    {
        $weightAccuracy = self::weightAccuracy();
        $sessionbranch = Legacy::sessionBranch();

        $rowitemcode = DB::table('tbl_item')->where('id', $id)->first();

        if ($getbranch === null || $getbranch === '' || (int) $getbranch === 0) {
            if ($sessionbranch === 'branch') {
                $cfrombranch = 'from_branch';
                $ctobranch = 'to_branch';
            } else {
                $cfrombranch = $sessionbranch;
                $ctobranch = $sessionbranch;
            }
            $cbranch = $sessionbranch;
        } else {
            $cbranch = (int) $getbranch;
            $cfrombranch = $cbranch;
            $ctobranch = $cbranch;
        }

        $transactions = [];

        /** Detail tables joined to their document for the date. */
        $addDetails = function (string $table, string $document, string $foreign, string $type, bool $isIn, array $where = []) use (&$transactions, $id, $cbranch) {
            $q = DB::table($table)->where('item_id', $id);
            foreach ($where as $column => $value) {
                $q->where($column, $value);
            }
            branch_scope($q, 'branch', $cbranch);

            foreach ($q->get() as $row) {
                $main = DB::table($document)->where('id', $row->{$foreign})->first();
                if (! $main || VoidedDocument::rowVoided($main)) { // a voided document is not listed (2026-11-18)
                    continue;
                }

                $transactions[] = [
                    'timestamp' => strtotime((string) $main->date),
                    'date' => $main->date,
                    'type' => $type,
                    'id' => $row->{$foreign},
                    'quantity' => $row->quantity,
                    'gweight' => $row->gweight,
                    'pweight' => PurityDifference::stockWeight($row), // a purchase line's at the standard purity
                    'branch' => fetchbranchname($row->branch),
                    'is_in' => $isIn,
                ];
            }
        };

        /** Tables that carry their own date (tbl_transaction_metal, tbl_transfer_metal). */
        $addRows = function (string $table, string $type, bool $isIn, array $where, string $branchColumn, int|string|null $branchValue, string $branchNameColumn) use (&$transactions, $id) {
            $q = DB::table($table)->where('item_id', $id);
            foreach ($where as $column => $value) {
                $q->where($column, $value);
            }
            branch_scope($q, $branchColumn, $branchValue);

            foreach ($q->get() as $row) {
                $transactions[] = [
                    'timestamp' => strtotime((string) $row->date),
                    'date' => $row->date,
                    'type' => $type,
                    'id' => $row->id,
                    'quantity' => $row->quantity,
                    'gweight' => $row->gweight,
                    'pweight' => $row->pweight,
                    'branch' => fetchbranchname($row->{$branchNameColumn}),
                    'is_in' => $isIn,
                ];
            }
        };

        $addDetails('tbl_bill_details', 'tbl_bill', 'bill_id', 'In - Metal Purchase', true);
        $addDetails('tbl_opening_details', 'tbl_opening', 'opening_id', 'In - Metal Opening', true);
        $addDetails('tbl_sales_return_details', 'tbl_sales_return', 'salesreturn_id', 'In - Metal Sales Return', true);
        $addDetails('tbl_exchange_metal_details', 'tbl_exchange_metal', 'exchange_metal_id', 'In - Metal Exchange', true, ['type' => 2]);
        $addRows('tbl_transaction_metal', 'In - Metal Transaction', true, ['to_party' => 0, 'type' => 2], 'branch', $cbranch, 'branch');

        $addDetails('tbl_purchase_return_details', 'tbl_purchase_return', 'purchasereturn_id', 'Out - Metal Purchase Return', false);
        $addDetails('tbl_exchange_metal_details', 'tbl_exchange_metal', 'exchange_metal_id', 'Out - Metal Exchange', false, ['type' => 1]);
        $addDetails('tbl_invoice_details', 'tbl_invoice', 'invoice_id', 'Out - Metal Sales', false);
        $addRows('tbl_transaction_metal', 'Out - Metal Transaction', false, ['to_party' => 0, 'type' => 1], 'branch', $cbranch, 'branch');

        $addRows('tbl_transfer_metal', 'In - Contra', true, [], 'to_branch', $ctobranch, 'to_branch');
        $addRows('tbl_transfer_metal', 'Out - Contra', false, [], 'from_branch', $cfrombranch, 'from_branch');

        // Step 1: chronological order, so the running balance is right
        usort($transactions, fn (array $a, array $b) => $a['timestamp'] <=> $b['timestamp']);

        $running_balance = 0;
        $total_gweight = 0;
        $total_pweight = 0;
        $total_quantity = 0;
        $total_credit = 0;
        $total_debit = 0;

        foreach ($transactions as &$tx) {
            if ($tx['is_in']) {
                $running_balance += $tx['gweight'];
                $total_credit += $tx['gweight'];
            } else {
                $running_balance -= $tx['gweight'];
                $total_debit += $tx['gweight'];
            }
            $tx['balance'] = $running_balance;

            $total_gweight += $tx['is_in'] ? $tx['gweight'] : -$tx['gweight'];
            $total_pweight += $tx['is_in'] ? $tx['pweight'] : -$tx['pweight'];
            $total_quantity += $tx['is_in'] ? $tx['quantity'] : -$tx['quantity'];
        }
        unset($tx);

        $item_code = (string) ($rowitemcode->item_code ?? '');

        // Step 2: the "impossible purity" rows first, the rest newest first
        usort($transactions, function (array $a, array $b) use ($item_code) {
            $is_high_a = self::isHighPurity($item_code, $a) ? 1 : 0;
            $is_high_b = self::isHighPurity($item_code, $b) ? 1 : 0;

            if ($is_high_a !== $is_high_b) {
                return $is_high_b <=> $is_high_a;
            }

            return $b['timestamp'] <=> $a['timestamp'];
        });

        $rows = [];

        foreach ($transactions as $tx) {
            $rows[] = [
                'date' => date('d/M/Y', $tx['timestamp']),
                'type' => $tx['type'],
                'id' => $tx['id'],
                'item_code' => $item_code,
                'quantity' => number_format((float) $tx['quantity'], 0).' <b>PC(s)</b>',
                'gweight' => number_format((float) $tx['gweight'], $weightAccuracy).' <b>g</b>',
                'pweight' => number_format((float) $tx['pweight'], $weightAccuracy).' <b>g</b>',
                'credit' => $tx['is_in'] ? number_format((float) $tx['gweight'], $weightAccuracy).' <b>g</b>' : '-',
                'debit' => $tx['is_in'] ? '-' : number_format((float) $tx['gweight'], $weightAccuracy).' <b>g</b>',
                'balance' => '<b>'.number_format((float) $tx['balance'], $weightAccuracy).' g</b>',
                'branch' => '<b>'.e((string) $tx['branch']).'</b>',
                '_highlight' => self::isHighPurity($item_code, $tx),
            ];
        }

        return [
            'rows' => $rows,
            'totals' => [
                'quantity' => (string) $total_quantity.' <b>Pc(s)</b>',
                'gweight' => number_format((float) $total_gweight, $weightAccuracy).' <b>g</b>',
                'pweight' => number_format((float) $total_pweight, $weightAccuracy).' <b>g</b>',
                'credit' => number_format((float) $total_credit, $weightAccuracy).' <b>g</b>',
                'debit' => number_format((float) $total_debit, $weightAccuracy).' <b>g</b>',
            ],
        ];
    }

    /** Legacy purity thresholds by item-code prefix. */
    protected static function isHighPurity(string $itemCode, array $tx): bool
    {
        $purity = ((float) $tx['gweight'] > 0) ? ((float) $tx['pweight'] / (float) $tx['gweight']) : 0.0;

        if (str_starts_with($itemCode, '21') && $purity > 0.880) {
            return true;
        }
        if (str_starts_with($itemCode, '22') && $purity > 0.920) {
            return true;
        }
        if (str_starts_with($itemCode, '18') && $purity > 0.750) {
            return true;
        }

        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage) => $this->paginateArray(
                $this->report()['rows'],
                $page,
                $recordsPerPage,
            ))
            // the legacy list had no paging; the totals below are computed over every row
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption('all')
            ->striped()
            ->recordClasses(fn (array $record): ?string => ($record['_highlight'] ?? false) ? 'ej-hl' : null)
            ->columns([
                TextColumn::make('date')->label('Date')->weight('bold')->color('danger'),
                TextColumn::make('type')->label('Type')->weight('bold'),
                TextColumn::make('id')->label('ID'),
                TextColumn::make('item_code')->label('Item Code'),
                self::cell('quantity', 'Quantity')->alignEnd(),
                self::cell('gweight', 'G.Weight')->alignEnd(),
                self::cell('pweight', 'P.Weight')->alignEnd(),
                self::cell('credit', 'Credit')->alignEnd(),
                self::cell('debit', 'Debit')->alignEnd(),
                self::cell('balance', 'Balance')->alignEnd(),
                self::cell('branch', 'Branch'),
            ]);
    }
}
