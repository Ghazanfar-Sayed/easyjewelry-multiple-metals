<?php

namespace App\Filament\Resources\MetalRevaluations\Pages;

use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\LegacyOptions;
use App\Services\MetalRates;
use App\Services\MetalRevaluationWriter as W;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/**
 * "Revalue Non-Barcoded Metal" — the panel twin of the classic /metalrevaluationnonbarcode grid,
 * and the sibling of CreateMetalRevaluation.
 *
 * Same document, same writer, same bulk making tool; the difference is what a row IS. Non-barcoded
 * stock has no per-piece identity, so a row is one AGGREGATE per item + branch — a SUM over
 * however many signed-delta rows the legacy rule has left behind — and it has no barcode, no
 * printed tag weight, no location and no Shopify id, but it does have a piece count.
 *
 * A separate page rather than a second section of the barcode grid, for the same reason the
 * classic pages are separate: the two kinds share only half their columns, and $rows here is keyed
 * by tbl_item.id while the barcode page keys it by tbl_item_barcode.id. Those id spaces OVERLAP,
 * so one grid holding both would be one off-by-one away from writing a piece's weight onto an
 * item's aggregate.
 *
 * Saving stores a DRAFT and moves no stock; posting happens on the view page.
 */
class CreateNonBarcodeRevaluation extends Page
{
    use ChoosesBranchFirst;

    protected static string $resource = MetalRevaluationResource::class;

    protected string $view = 'filament.resources.metal-revaluations.pages.create-non-barcode';

    protected static ?string $title = 'Revalue Non-Barcoded Metal';

    #[Url(as: 'branch')]
    public ?int $branch = null;

    #[Url(as: 'karat')]
    public ?string $karat = '';

    #[Url(as: 'item')]
    public ?int $itemId = 0;

    #[Url(as: 'loaded')]
    public bool $loaded = false;

    /** Editable state, keyed by tbl_item.id. There is no tag weight: this stock is never tagged. */
    public array $rows = [];

    /** Ticked rows for the bulk adjustment, keyed by tbl_item.id. */
    public array $selected = [];

    /** Client-side style filter over the loaded items (item code / karat / description). */
    public string $search = '';

    // ---- the bulk making adjustment toolbar ----
    public string $bulkValue = '';

    public string $bulkMode = W::BULK_PERCENT;

    public string $bulkBasis = W::BASIS_PER_GRAM;

    public string $bulkScope = 'selected';

    public ?array $data = [];

    /** @var array<int, object>|null */
    protected ?array $rowCache = null;

    public function mount(): void
    {
        abort_unless(MetalRevaluationResource::permits('create'), 403);

        $this->branch = (int) ($this->branch ?: Legacy::branch());

        validatepermission(Legacy::sessionBranch(), (int) $this->branch);

        $this->form->fill([
            'date' => now()->toDateString(),
            'reference' => '',
            'description' => '',
            // 0 means "every branch", which is not a place stock lives: the select below makes
            // the user name one before anything can be loaded.
            'branch' => $this->branch > 0 ? $this->branch : null,
            'karat' => $this->karat ?: null,
            'itemId' => $this->itemId ?: null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([
                    Section::make('Revaluation')
                        ->columns(['md' => 2, 'xl' => 4])
                        ->schema([
                            TextInput::make('reference')
                                ->label('Reference')
                                ->maxLength(100),

                            DatePicker::make('date')
                                ->label('Date')
                                ->native(false)
                                ->displayFormat('d/m/Y')
                                ->required(),

                            TextInput::make('description')
                                ->label('Description')
                                ->maxLength(2000)
                                ->columnSpan(2),
                        ]),

                    // No Location select: tbl_item has no location column, because a location is a
                    // per-piece idea and this stock is an aggregate per item and branch.
                    Section::make('Load stock')
                        ->columns(['md' => 2, 'xl' => 3])
                        ->schema([
                            // Stock is per branch, so a revaluation needs one named. A user tied
                            // to a single branch sees only that branch here.
                            Select::make('branch')
                                ->label('Branch')
                                ->placeholder('Choose a branch')
                                ->options(fn () => LegacyOptions::userBranches())
                                ->required()
                                ->afterStateUpdated(function ($state): void {
                                    $this->branch = (int) $state;
                                    $this->rowCache = null;
                                    $this->rows = [];
                                    $this->selected = [];
                                    $this->loaded = false;
                                })
                                ->disabled(fn (): bool => $this->filtersLocked())
                                ->live(),

                            Select::make('karat')
                                ->label('Karat')
                                ->placeholder('All karats')
                                ->options(fn () => array_combine(MetalRates::karats(), MetalRates::karats()))
                                ->afterStateUpdated(fn ($state) => $this->karat = (string) $state)
                                ->disabled(fn (): bool => $this->filtersLocked())
                                ->live(),

                            Select::make('itemId')
                                ->label('Item code')
                                ->placeholder('All items')
                                ->searchable()
                                ->options(fn () => DB::table('tbl_item')->where('barcodeable', W::KIND_NONBARCODE)
                                    ->orderBy('item_code')->pluck('item_code', 'id')->all())
                                ->afterStateUpdated(fn ($state) => $this->itemId = (int) $state)
                                ->disabled(fn (): bool => $this->filtersLocked())
                                ->live(),
                        ]),
                ])
                    ->id('form')
                    ->livewireSubmitHandler('save'),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('load')
                ->label('Load')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('primary')
                ->action('load'),

            Action::make('save')
                ->label('Save Draft')
                ->icon(Heroicon::OutlinedCheck)
                ->color('success')
                ->visible(fn (): bool => $this->loaded && $this->loadedRows() !== [])
                // Save is a page action, not a CreateRecord submit, so the closing date is
                // guarded with ClosingDateFields rather than the GuardsClosingDateOnCreate hook.
                ->schema([ClosingDateFields::passwordField()])
                ->action(fn (array $data) => $this->save($data['closing_password'] ?? null)),

            Action::make('barcoded')
                ->label('Revalue Barcoded')
                ->icon(Heroicon::OutlinedQrCode)
                ->color('gray')
                ->url(fn () => CreateMetalRevaluation::getUrl()),

            Action::make('list')
                ->label('Revaluations')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->url(fn () => MetalRevaluationResource::getUrl('index')),
        ];
    }

    /** Step 2 — the filtered Load. */
    public function load(): void
    {
        $state = $this->form->getState();

        $this->branch = (int) ($state['branch'] ?? $this->branch);

        if ($this->branch <= 0) {
            Notification::make()->warning()->title('Choose a branch')
                ->body('Stock is held per branch, so a revaluation has to name one.')->send();

            return;
        }

        validatepermission(Legacy::sessionBranch(), (int) $this->branch);

        $this->karat = trim((string) ($state['karat'] ?? ''));
        $this->itemId = (int) ($state['itemId'] ?? 0);

        $this->rowCache = null;
        $this->rows = [];
        $this->selected = [];
        $this->search = '';
        $this->loaded = true;

        if ($this->matchCount() > W::MAX_ROWS) {
            Notification::make()->warning()
                ->title('Too many items to load at once')
                ->body(number_format($this->matchCount()).' items match this filter, and at most '
                    .number_format(W::MAX_ROWS).' rows can be loaded at once. Narrow it by karat or item code.')
                ->send();

            return;
        }

        $this->fillRows();
    }

    /** One editable entry per loaded item (EditNonBarcodeRevaluation starts them from the draft's lines). */
    protected function fillRows(): void
    {
        foreach ($this->loadedRows() as $row) {
            $this->rows[(int) $row->id] = $this->initialRow($row);
        }
    }

    protected function initialRow(object $row): array
    {
        return [
            'new_gweight' => '',
            'new_unitmaking' => '',
            'new_amount' => '',
        ];
    }

    /** Who may save the grid: create here, EditNonBarcodeRevaluation widens it to edit. */
    protected function mayWrite(): bool
    {
        return MetalRevaluationResource::permits('create');
    }

    /** The filter is the draft's own on the edit page, so it cannot be changed there. */
    protected function filtersLocked(): bool
    {
        return false;
    }

    /**
     * Stores the grid as a draft (a new one, or $existingId re-stored by the edit page) — the
     * third argument, not the second: these rows are keyed by tbl_item.id.
     * null = refused before anything was written (the edit page's edit-conflict check).
     */
    protected function writeDraft(array $header, ?int $existingId = null): ?array
    {
        return W::saveDraft($header, [], $this->rows, Legacy::userId(), $existingId);
    }

    /**
     * The headline feature: raise or lower the making of the ticked rows — or of every row
     * currently shown — by a percentage or a fixed figure.
     *
     * The rate is always taken from what stock holds NOW, not from whatever is already typed, so
     * pressing Apply twice does not silently compound. Note that a percentage cannot lift a rate
     * of 0, and non-barcoded stock starts with no rate until a document gives it one — so the
     * first rate has to be set with a fixed figure.
     */
    public function applyBulk(): void
    {
        if (trim($this->bulkValue) === '') {
            Notification::make()->warning()->title('Enter a figure')
                ->body('Type how much to change making by first.')->send();

            return;
        }

        $value = W::num($this->bulkValue);
        $scoped = $this->bulkScope === 'selected' ? $this->selectedRows() : $this->visibleRows();

        if ($scoped === []) {
            Notification::make()->warning()->title('No rows chosen')
                ->body($this->bulkScope === 'selected'
                    ? 'Tick the rows to change, or switch to "All rows shown".'
                    : 'No rows are shown.')
                ->send();

            return;
        }

        foreach ($scoped as $row) {
            $id = (int) $row->id;
            $gweight = (float) $row->gweight;

            $rate = W::bulkRate($row->unitmaking, $gweight, $this->bulkMode, $value, $this->bulkBasis);

            $this->rows[$id]['new_unitmaking'] = number_format($rate, W::amountAccuracy(), '.', '');
            $this->rows[$id]['new_amount'] = number_format(
                W::totalMaking($rate, $gweight), W::amountAccuracy(), '.', ''
            );
        }

        Notification::make()->success()
            ->title('Applied to '.count($scoped).(count($scoped) === 1 ? ' row' : ' rows'))
            ->body('Review the New Amount column, then Save Draft. Nothing has been written yet.')
            ->send();
    }

    public function tickAllShown(): void
    {
        foreach ($this->visibleRows() as $row) {
            $this->selected[(int) $row->id] = true;
        }
    }

    public function untickAll(): void
    {
        $this->selected = [];
    }

    /** Step 4-6 happen per row; the writer recomputes everything server-side anyway. */
    public function save(?string $closingPassword = null): void
    {
        abort_unless($this->mayWrite(), 403);

        $state = $this->form->getState();

        $this->branch = (int) ($state['branch'] ?? $this->branch);

        if ($this->branch <= 0) {
            Notification::make()->warning()->title('Choose a branch')
                ->body('Stock is held per branch, so a revaluation has to name one.')->send();

            return;
        }

        validatepermission(Legacy::sessionBranch(), (int) $this->branch);

        $date = todbdate((string) ($state['date'] ?? ''), date('Y-m-d'));

        if (! ClosingDateFields::authorize([[$date, (int) $this->branch]], $closingPassword)) {
            return;
        }

        $header = [
            'reference' => (string) ($state['reference'] ?? ''),
            'date' => (string) ($state['date'] ?? ''),
            'branch' => (int) $this->branch,
            'description' => (string) ($state['description'] ?? ''),
            'filter_karat' => (string) $this->karat,
            'filter_item_id' => (int) $this->itemId,
            'filter_location' => 0,
        ];

        $result = $this->writeDraft($header);

        if ($result === null) {
            return;
        }

        if ($result['over_cap']) {
            Notification::make()->warning()->title('Too many rows')
                ->body('At most '.number_format(W::MAX_ROWS).' rows can be saved at once.')->send();

            return;
        }

        if ($result['id'] === 0) {
            Notification::make()->warning()->title('Nothing to save')
                ->body($result['invalid'] === []
                    ? 'No row was changed, so nothing was saved.'
                    : 'No row was saved: a gross weight of zero or less, a negative making rate, or no stock on hand, is not a revaluation.')
                ->send();

            return;
        }

        $body = 'Draft saved with '.$result['lines'].' changed '.($result['lines'] === 1 ? 'row' : 'rows')
            .'. Stock is unchanged until it is approved and posted.';

        if ($result['invalid'] !== []) {
            $body .= ' '.count($result['invalid']).' row(s) were ignored for a zero weight, a negative rate,'
                .' or having no stock on hand.';
        }

        Notification::make()->success()->title('Draft saved')->body($body)->send();

        $this->redirect(ViewMetalRevaluation::getUrl(['record' => $result['id']]), navigate: false);
    }

    public function matchCount(): int
    {
        // NOT $this->stockQuery()->count(): the query is grouped, so count() would return the size
        // of the FIRST group instead of the number of groups, and would ignore the HAVING.
        return $this->branch > 0
            ? (int) DB::query()->fromSub($this->stockQuery(), 'nb')->count()
            : 0;
    }

    /**
     * The non-barcoded stock a revaluation may touch: ONE AGGREGATE per item in this branch.
     *
     * Deliberately NOT fetchavailabilitynonbarcodes(): that helper derives stock from the eleven
     * transaction tables, which is a different number from the balance this page writes to — and
     * MetalRevaluationWriter::nonBarcodeLine() re-reads exactly this aggregate when the draft is
     * saved, so the Old columns and the stored line can never disagree.
     *
     * There is no available / layaway / soldtoshopify triple (an aggregate carries no such flags).
     * Items with nothing on hand are excluded: a rate on no weight is not a revaluation.
     */
    protected function stockQuery()
    {
        $query = DB::table('tbl_item_nonbarcode as n')
            ->join('tbl_item as i', 'i.id', '=', 'n.item_id')
            // exactly 2, never <> 1: BranchStock documents that other values exist and hold nothing
            ->where('i.barcodeable', W::KIND_NONBARCODE)
            ->where('n.branch', (int) $this->branch);

        branch_scope($query, 'n.branch', Legacy::sessionBranch());

        if (trim((string) $this->karat) !== '') {
            $query->where('i.karat', $this->karat);
        }

        if ((int) $this->itemId > 0) {
            $query->where('n.item_id', (int) $this->itemId);
        }

        return $query
            ->groupBy('n.item_id', 'i.item_code', 'i.karat', 'i.description', 'i.actual_purity')
            ->havingRaw('COALESCE(SUM(n.rem_gweight), 0) > 0')
            ->orderBy('i.item_code')
            ->selectRaw('n.item_id AS id, i.item_code, i.karat, i.description,
                         i.actual_purity AS purity,
                         COALESCE(SUM(n.rem_qty),0) AS quantity,
                         COALESCE(SUM(n.rem_gweight),0) AS gweight,
                         COALESCE(SUM(n.rem_pweight),0) AS pweight,
                         COALESCE(SUM(n.unitmaking * n.rem_gweight),0) AS making,
                         COALESCE(SUM(n.unitmaking * n.rem_gweight),0)
                             / NULLIF(SUM(n.rem_gweight),0) AS unitmaking,
                         COUNT(n.id) AS stock_rows');
    }

    /**
     * The read-only columns, cached per request so they stay OUT of the Livewire snapshot
     * (only $rows and $selected are serialised).
     *
     * @return array<int, object>
     */
    public function loadedRows(): array
    {
        if ($this->rowCache !== null) {
            return $this->rowCache;
        }

        if (! $this->loaded || $this->branch <= 0 || $this->matchCount() > W::MAX_ROWS) {
            return $this->rowCache = [];
        }

        return $this->rowCache = $this->stockQuery()->get()->all();
    }

    /** The loaded items the search box leaves visible. */
    public function visibleRows(): array
    {
        $q = trim(mb_strtolower($this->search));

        if ($q === '') {
            return $this->loadedRows();
        }

        return array_values(array_filter(
            $this->loadedRows(),
            fn ($row) => str_contains(mb_strtolower(
                $row->item_code.' '.$row->karat.' '.$row->description
            ), $q)
        ));
    }

    /** @return array<int, object> */
    public function selectedRows(): array
    {
        return array_values(array_filter(
            $this->loadedRows(),
            fn ($row) => ! empty($this->selected[(int) $row->id])
        ));
    }

    public function selectedCount(): int
    {
        return count(array_filter($this->selected));
    }

    /**
     * The step 6 summary. Mirrors the writer: a blank New column means "keep what stock has", and
     * the rate is the authority because it is the only thing stock keeps. The old making is the
     * SUM the Load query read, not rate x weight, so a multi-row aggregate agrees with the reports.
     *
     * @return array{rows:int, old_gweight:float, new_gweight:float, old_making:float, new_making:float, amount_difference:float, weight_difference:float}
     */
    public function totals(): array
    {
        $t = [
            'rows' => 0, 'old_gweight' => 0.0, 'new_gweight' => 0.0,
            'old_making' => 0.0, 'new_making' => 0.0,
            'amount_difference' => 0.0, 'weight_difference' => 0.0,
        ];

        foreach ($this->loadedRows() as $row) {
            $diff = $this->rowDiff($row);

            if (! $diff['touched']) {
                continue;
            }

            $t['rows']++;
            $t['old_gweight'] += (float) $row->gweight;
            $t['new_gweight'] += $diff['new_gweight'];
            $t['old_making'] += (float) $row->making;
            $t['new_making'] += $diff['new_making'];
        }

        $t['weight_difference'] = round($t['new_gweight'] - $t['old_gweight'], W::weightAccuracy());
        $t['amount_difference'] = round($t['new_making'] - $t['old_making'], W::amountAccuracy());

        return $t;
    }

    /** One row's live effective figures, for the grid. */
    public function rowDiff(object $row): array
    {
        $in = $this->rows[(int) $row->id] ?? [];

        $touched = ! W::blank($in['new_gweight'] ?? null)
            || ! W::blank($in['new_unitmaking'] ?? null)
            || ! W::blank($in['new_amount'] ?? null);

        $oldG = (float) $row->gweight;
        $oldMaking = (float) $row->making;

        if (! $touched) {
            return [
                'touched' => false, 'weight' => 0.0, 'amount' => 0.0,
                'new_gweight' => $oldG, 'new_making' => $oldMaking,
            ];
        }

        $g = W::blank($in['new_gweight'] ?? null) ? $oldG : W::num($in['new_gweight']);

        $unit = match (true) {
            ! W::blank($in['new_unitmaking'] ?? null) => W::num($in['new_unitmaking']),
            ! W::blank($in['new_amount'] ?? null) => W::unitMaking(W::num($in['new_amount']), $g),
            default => (float) $row->unitmaking,
        };

        $newMaking = W::totalMaking($unit, $g);

        return [
            'touched' => true,
            'weight' => round($g - $oldG, W::weightAccuracy()),
            'amount' => round($newMaking - $oldMaking, W::amountAccuracy()),
            'new_gweight' => $g,
            'new_making' => $newMaking,
        ];
    }

    public function weightAccuracy(): int
    {
        return W::weightAccuracy();
    }

    public function amountAccuracy(): int
    {
        return W::amountAccuracy();
    }

    /** fetchbranchname() returns null for an unknown id, and branch 0 is never a real branch. */
    public function branchName(): string
    {
        return (string) (fetchbranchname((int) $this->branch) ?: 'no branch chosen');
    }
}
