<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Items\NonBarcodeStock;
use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\Barcodes\BarcodeResource;
use App\Http\Controllers\Pages\BranchController;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/**
 * Filament replacement for branch.php (BranchController) — the per-branch stock
 * summary: every item that holds stock in one branch, partitioned by karat with a
 * subtotal per karat and a grand total.
 *
 * Reached as /admin/branch-stock?branch=<id> (plus &show_zero=1); the panel
 * provider adds one sidebar item per visible branch, exactly like the legacy
 * "Branches" sidebar section did.
 *
 * Legacy rules reproduced 1:1:
 *  - validatepermission($sessionbranch, ?branch=) first;
 *  - items ordered by karat then id;
 *  - barcodeable = 1 items are summed from tbl_item_barcode (available = 0, this
 *    branch): count(id) quantity, sum(gweight), sum(pweight); barcodeable = 2 items
 *    come from fetchavailabilitynonbarcodes($item, $branch); anything else stays 0
 *    and has no View link;
 *  - the ?show_zero= switch INVERTS the list: off (default) hides the items whose
 *    g.weight and p.weight are both zero, on shows *only* those items;
 *  - the Barcoding Status badge is checkbarcodingstatusbyitemid();
 *  - Total Making = SUM(unitmaking × gweight) of the available barcodes, plus, for a
 *    non-barcoded item, fetchnonbarcodemakingrate() × the weight shown (0 until some
 *    document gives that stock a rate); every karat group and the grand total show their purity
 *    (pweight / gweight) and "Check purity accuracy" compares each group with
 *    BranchController::EXPECTED_PURITY (newer legacy branch.php).
 *
 * Added with the metal types: a tab per metal the branch trades (?metal=, Reports\Support\HasMetalTabs,
 * no "All metals": grams of different metals are never added), each listing that metal's items only
 * with its own grand total; the purity check is BranchController::purityStatus() (Gold against the
 * karat map, any other metal against its items' standard purity, skipped without one).
 */
class BranchStock extends Page
{
    use ExportsReport;
    use HasMetalTabs;
    use PrintsReport;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Branches';

    protected static ?string $slug = 'branch-stock';

    protected string $view = 'filament.pages.branch-stock';

    #[Url(as: 'branch')]
    public ?int $branch = 0;

    #[Url(as: 'show_zero')]
    public ?int $showZero = null;

    /** @var array<string, mixed>|null */
    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('branch');
    }

    public function mount(): void
    {
        // legacy validatepermission($sessionbranch, $branch)
        validatepermission(Legacy::sessionBranch(), (int) $this->branch);
    }

    public function isShowZero(): bool
    {
        return (int) $this->showZero === 1;
    }

    public function branchRow(): ?object
    {
        static $row = false;

        if ($row === false) {
            $row = DB::table('tbl_branch')->where('id', (int) $this->branch)->first();
        }

        return $row;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return (string) ($this->branchRow()->name ?? '');
    }

    /** The tabs are the metals of the branch shown (?branch=), not the session branch's. */
    protected function metalTabsBranch(): int|string|null
    {
        return (int) $this->branch;
    }

    /** A tab link keeps the branch and the zero switch. */
    protected function metalTabQuery(): array
    {
        return $this->extraPrintQuery();
    }

    protected function extraPrintQuery(): array
    {
        return array_filter([
            'branch' => (int) $this->branch,
            'show_zero' => $this->isShowZero() ? 1 : null,
        ], fn ($value) => $value !== null);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('toggleZero')
                ->label(fn (): string => $this->isShowZero() ? 'Hide zero items' : 'Show zero items')
                ->icon(fn () => $this->isShowZero() ? Heroicon::OutlinedEyeSlash : Heroicon::OutlinedEye)
                ->color(fn (): string => $this->isShowZero() ? 'danger' : 'success')
                ->url(fn (): string => static::getUrl(array_filter([
                    'branch' => (int) $this->branch,
                    'show_zero' => $this->isShowZero() ? null : 1,
                    // stays on the open metal tab
                    'metal' => $this->metalTabs()->show() ? $this->metalTabs()->current : null,
                ], fn ($value) => $value !== null))),
            // legacy #purityAccuracyModal
            Action::make('purityAccuracy')
                ->label('Check purity accuracy')
                ->icon(Heroicon::OutlinedCalculator)
                ->color('info')
                ->modalHeading(fn (): string => 'Purity Summary & Accuracy Report - '.$this->metalTabs()->title((string) ($this->branchRow()->name ?? '')))
                ->modalIcon(Heroicon::OutlinedCalculator)
                ->modalWidth('6xl')
                ->modalContent(fn () => view('filament.pages.branch-stock-purity', ['report' => $this->report()]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close'),
            $this->printAction(),
            $this->exportAction(),
        ];
    }

    /** @return array{groups: array<int|string, array<string, mixed>>, totals: array<string, float>} */
    public function report(): array
    {
        return $this->report ??= self::build((int) $this->branch, $this->isShowZero(), $this->metalId() ?? Metal::GOLD);
    }

    /**
     * BranchController::index(): of one metal's items when $metal is given (the open metal tab), of
     * every item otherwise (the home dashboard, which splits the rows by their 'metal').
     *
     * @return array{groups: array<int|string, array<string, mixed>>, totals: array<string, float>}
     */
    public static function build(int $branch, bool $showZero, ?int $metal = null): array
    {
        $items = Metal::whereMetal(DB::table('tbl_item'), $metal)->orderBy('karat')->orderBy('id')->get();
        $metals = Metal::options();

        $groups = [];
        $tquantity = 0.0;
        $tgweight = 0.0;
        $tpweight = 0.0;
        $tmaking = 0.0;

        foreach ($items as $item) {
            $quantity = 0.0;
            $gweight = 0.0;
            $pweight = 0.0;
            $making = 0.0;
            $viewUrl = null;

            if ((int) $item->barcodeable === 1) {
                $sub = DB::table('tbl_item_barcode')
                    ->where('available', 0)
                    ->where('branch', $branch)
                    ->where('item_id', $item->id)
                    ->selectRaw('SUM(pweight) AS tpweight, SUM(gweight) AS tgweight, COUNT(id) AS tquantity, SUM(unitmaking * gweight) AS tmaking')
                    ->first();

                $quantity = (float) ($sub->tquantity ?? 0);
                $gweight = (float) ($sub->tgweight ?? 0);
                $pweight = (float) ($sub->tpweight ?? 0);
                $making = (float) ($sub->tmaking ?? 0);

                $viewUrl = BarcodeResource::getUrl('index', ['filters' => ['item_id' => ['value' => $item->id]]]);
            } elseif ((int) $item->barcodeable === 2) {
                [$quantity, $gweight, $pweight] = fetchavailabilitynonbarcodes($item->id, $branch);
                $quantity = (float) $quantity;
                $gweight = (float) $gweight;
                $pweight = (float) $pweight;

                // Non-barcoded stock carries a making rate of its own now
                // (tbl_item_nonbarcode.unitmaking, set by purchases/openings and re-stated by a
                // metal revaluation), so this is no longer always zero. The rate is multiplied by
                // the weight THIS PAGE prints rather than taken as SUM(unitmaking * rem_gweight)
                // off the balance table, so the row stays internally consistent: making / gweight
                // is a rate a reader can look up. With no rate set it is 0, exactly as before.
                $making = round(fetchnonbarcodemakingrate($item->id, $branch) * $gweight, (int) cfg('amount_accuracy', 2));

                $viewUrl = NonBarcodeStock::getUrl(['id' => $item->id, 'filters' => ['branch' => $branch]]);
            }

            // legacy: show_zero INVERTS the list
            if ($showZero) {
                if ($gweight != 0 || $pweight != 0) {
                    continue;
                }
            } else {
                if ($gweight == 0 && $pweight == 0) {
                    continue;
                }
            }

            $karat = $item->karat;
            $itemMetal = Metal::normalise($item->metal_type_id ?? null, $metals);

            $groups[$karat]['karat'] ??= $karat;
            $groups[$karat]['metal'] ??= $metal ?? $itemMetal;
            // another metal's group is checked against its items' standard purity, by gross weight
            if ((float) $item->standard_purity > 0) {
                $groups[$karat]['standard'] = ($groups[$karat]['standard'] ?? 0) + $gweight * (float) $item->standard_purity;
                $groups[$karat]['standard_weight'] = ($groups[$karat]['standard_weight'] ?? 0) + $gweight;
            }
            $groups[$karat]['quantity'] = ($groups[$karat]['quantity'] ?? 0) + $quantity;
            $groups[$karat]['gweight'] = ($groups[$karat]['gweight'] ?? 0) + $gweight;
            $groups[$karat]['pweight'] = ($groups[$karat]['pweight'] ?? 0) + $pweight;
            $groups[$karat]['making'] = ($groups[$karat]['making'] ?? 0) + $making;
            $groups[$karat]['rows'][] = [
                'id' => (int) $item->id,
                'karat' => (string) $karat,
                'metal' => $itemMetal,
                'item_code' => (string) $item->item_code,
                // 1 barcoded / 2 non-barcoded (the home dashboard splits the stock by it)
                'barcodeable' => (int) $item->barcodeable,
                'description' => (string) $item->description,
                'quantity' => $quantity,
                'gweight' => $gweight,
                'pweight' => $pweight,
                'making' => $making,
                // checkbarcodingstatusbyitemid() returns an AdminLTE badge; keep the wording only
                'status' => str_contains(checkbarcodingstatusbyitemid($item->id), 'In-complete') ? 'In-complete' : 'Complete',
                'view_url' => $viewUrl,
            ];

            $tquantity += $quantity;
            $tgweight += $gweight;
            $tpweight += $pweight;
            $tmaking += $making;
        }

        foreach ($groups as $karat => $group) {
            $purity = $group['gweight'] > 0 ? $group['pweight'] / $group['gweight'] : 0.0;
            $expected = ($group['standard_weight'] ?? 0) > 0 ? $group['standard'] / $group['standard_weight'] : null;
            $groups[$karat]['purity'] = $purity;
            $groups[$karat]['expected'] = $expected;
            // null: no check (another metal whose items have no standard purity)
            $groups[$karat]['purity_ok'] = BranchController::purityStatus($group['metal'], $karat, $purity, $expected);
            $groups[$karat]['label'] = BranchController::groupLabel($group['metal'], $karat);
        }

        return [
            'groups' => $groups,
            'totals' => [
                'quantity' => $tquantity,
                'gweight' => $tgweight,
                'pweight' => $tpweight,
                'making' => $tmaking,
                'purity' => $tgweight > 0 ? $tpweight / $tgweight : 0.0,
            ],
        ];
    }
}
