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
 * "Revalue Metal" — the panel twin of the classic /metalrevaluation grid.
 *
 * A custom resource page rather than a CreateRecord with a Repeater: the grid loads up to
 * W::MAX_ROWS pieces in one go, which a Repeater cannot carry. The editable state is modelled on
 * App\Filament\Pages\Barcodes\PrintBatch — $rows holds ONLY the four editable values per piece
 * (wire:model is deferred, so typing costs no round trip) while the read-only columns come from a
 * per-request cache keyed by the loaded id list.
 *
 * The bulk making adjustment runs SERVER side (applyBulk()) rather than in the browser: it has to
 * rewrite values that are bound with a deferred wire:model, and mutating $rows directly is exact,
 * whereas poking the DOM would need a synthetic input event per cell to be seen at all.
 *
 * Saving stores a DRAFT and moves no stock; posting happens on the view page.
 */
class CreateMetalRevaluation extends Page
{
    use ChoosesBranchFirst;

    protected static string $resource = MetalRevaluationResource::class;

    protected string $view = 'filament.resources.metal-revaluations.pages.create';

    protected static ?string $title = 'Revalue Metal';

    #[Url(as: 'branch')]
    public ?int $branch = null;

    #[Url(as: 'karat')]
    public ?string $karat = '';

    #[Url(as: 'item')]
    public ?int $itemId = 0;

    #[Url(as: 'location')]
    public ?int $location = 0;

    #[Url(as: 'loaded')]
    public bool $loaded = false;

    /** Editable state, keyed by tbl_item_barcode.id. */
    public array $rows = [];

    /** Ticked rows for the bulk adjustment, keyed by tbl_item_barcode.id. */
    public array $selected = [];

    /** Client-side style filter over the loaded pieces (barcode / item code / description). */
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

                    Section::make('Load stock')
                        ->columns(['md' => 2, 'xl' => 4])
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
                                ->options(fn () => DB::table('tbl_item')->where('barcodeable', 1)
                                    ->orderBy('item_code')->pluck('item_code', 'id')->all())
                                ->afterStateUpdated(fn ($state) => $this->itemId = (int) $state)
                                ->disabled(fn (): bool => $this->filtersLocked())
                                ->live(),

                            Select::make('location')
                                ->label('Location')
                                ->placeholder('All locations')
                                ->options(fn () => DB::table('tbl_location')->orderBy('code')->pluck('code', 'id')->all())
                                ->afterStateUpdated(fn ($state) => $this->location = (int) $state)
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
        $this->location = (int) ($state['location'] ?? 0);

        $this->rowCache = null;
        $this->rows = [];
        $this->selected = [];
        $this->search = '';
        $this->loaded = true;

        if ($this->matchCount() > W::MAX_ROWS) {
            Notification::make()->warning()
                ->title('Too many pieces to load at once')
                ->body(number_format($this->matchCount()).' pieces match this filter, and at most '
                    .number_format(W::MAX_ROWS).' rows can be loaded at once. Narrow it by karat, item code or location.')
                ->send();

            return;
        }

        $this->fillRows();
    }

    /** One editable entry per loaded piece (EditMetalRevaluation starts them from the draft's lines). */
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
            'new_gweighttag' => '',
            'new_unitmaking' => '',
            'new_amount' => '',
        ];
    }

    /** Who may save the grid: create here, EditMetalRevaluation widens it to edit. */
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
     * Stores the grid as a draft (a new one, or $existingId re-stored by the edit page).
     * null = refused before anything was written (the edit page's edit-conflict check).
     */
    protected function writeDraft(array $header, ?int $existingId = null): ?array
    {
        return W::saveDraft($header, $this->rows, [], Legacy::userId(), $existingId);
    }

    /**
     * The headline feature: raise or lower the making of the ticked rows — or of every row
     * currently shown — by a percentage or a fixed figure.
     *
     * The rate is always taken from what stock holds NOW, not from whatever is already typed, so
     * pressing Apply twice does not silently compound.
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
            'filter_location' => (int) $this->location,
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
                    : 'No row was saved: a gross weight of zero or less, or a negative making rate, is not a revaluation.')
                ->send();

            return;
        }

        $body = 'Draft saved with '.$result['lines'].' changed '.($result['lines'] === 1 ? 'row' : 'rows')
            .'. Stock is unchanged until it is approved and posted.';

        if ($result['invalid'] !== []) {
            $body .= ' '.count($result['invalid']).' row(s) were ignored for a zero weight or a negative rate.';
        }

        Notification::make()->success()->title('Draft saved')->body($body)->send();

        $this->redirect(ViewMetalRevaluation::getUrl(['record' => $result['id']]), navigate: false);
    }

    public function matchCount(): int
    {
        return $this->branch > 0 ? (int) $this->stockQuery()->count() : 0;
    }

    /**
     * The pieces a revaluation may touch. available / layaway / soldtoshopify must all be clear:
     * revaluing a sold piece would silently rewrite the making profit of a closed invoice, because
     * the Trading P&L (TradingProfitService) reads the live barcode row's making. Deliberately NOT filtering `gweight != 0` the
     * way getavailableitems() does — a piece whose weight was never entered is what this is for.
     */
    protected function stockQuery()
    {
        $query = DB::table('tbl_item_barcode as b')
            ->join('tbl_item as i', 'i.id', '=', 'b.item_id')
            ->where('b.available', 0)
            ->where('b.layaway', 0)
            ->where('b.soldtoshopify', 0)
            ->where('b.branch', (int) $this->branch);

        branch_scope($query, 'b.branch', Legacy::sessionBranch());

        if (trim((string) $this->karat) !== '') {
            $query->where('i.karat', $this->karat);
        }

        if ((int) $this->itemId > 0) {
            $query->where('b.item_id', (int) $this->itemId);
        }

        if ((int) $this->location > 0) {
            $query->where('b.location', (int) $this->location);
        }

        return $query;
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

        return $this->rowCache = $this->stockQuery()
            ->orderBy('i.item_code')->orderBy('b.id')
            ->selectRaw('b.id, b.barcode, b.item_id, b.description, b.purity, b.gweight, b.gweighttag,
                         b.pweight, b.unitmaking, b.location, b.shopifyid, i.item_code, i.karat,
                         b.unitmaking * b.gweight AS making')
            ->get()
            ->all();
    }

    /** The loaded pieces the search box leaves visible. */
    public function visibleRows(): array
    {
        $q = trim(mb_strtolower($this->search));

        if ($q === '') {
            return $this->loadedRows();
        }

        return array_values(array_filter(
            $this->loadedRows(),
            fn ($row) => str_contains(mb_strtolower(
                $row->barcode.' '.$row->item_code.' '.$row->description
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
     * the rate is the authority because it is the only thing stock keeps.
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
            $in = $this->rows[(int) $row->id] ?? [];

            $touched = ! W::blank($in['new_gweight'] ?? null)
                || ! W::blank($in['new_gweighttag'] ?? null)
                || ! W::blank($in['new_unitmaking'] ?? null)
                || ! W::blank($in['new_amount'] ?? null);

            if (! $touched) {
                continue;
            }

            $oldG = (float) $row->gweight;
            $oldUnit = (float) $row->unitmaking;
            $g = W::blank($in['new_gweight'] ?? null) ? $oldG : W::num($in['new_gweight']);

            $unit = match (true) {
                ! W::blank($in['new_unitmaking'] ?? null) => W::num($in['new_unitmaking']),
                ! W::blank($in['new_amount'] ?? null) => W::unitMaking(W::num($in['new_amount']), $g),
                default => $oldUnit,
            };

            $t['rows']++;
            $t['old_gweight'] += $oldG;
            $t['new_gweight'] += $g;
            $t['old_making'] += W::totalMaking($oldUnit, $oldG);
            $t['new_making'] += W::totalMaking($unit, $g);
        }

        $t['weight_difference'] = round($t['new_gweight'] - $t['old_gweight'], W::weightAccuracy());
        $t['amount_difference'] = round($t['new_making'] - $t['old_making'], W::amountAccuracy());

        return $t;
    }

    /** One row's live difference figures, for the grid. */
    public function rowDiff(object $row): array
    {
        $in = $this->rows[(int) $row->id] ?? [];

        $touched = ! W::blank($in['new_gweight'] ?? null)
            || ! W::blank($in['new_gweighttag'] ?? null)
            || ! W::blank($in['new_unitmaking'] ?? null)
            || ! W::blank($in['new_amount'] ?? null);

        if (! $touched) {
            return ['touched' => false, 'weight' => 0.0, 'amount' => 0.0];
        }

        $oldG = (float) $row->gweight;
        $oldUnit = (float) $row->unitmaking;
        $g = W::blank($in['new_gweight'] ?? null) ? $oldG : W::num($in['new_gweight']);

        $unit = match (true) {
            ! W::blank($in['new_unitmaking'] ?? null) => W::num($in['new_unitmaking']),
            ! W::blank($in['new_amount'] ?? null) => W::unitMaking(W::num($in['new_amount']), $g),
            default => $oldUnit,
        };

        return [
            'touched' => true,
            'weight' => round($g - $oldG, W::weightAccuracy()),
            'amount' => round(W::totalMaking($unit, $g) - W::totalMaking($oldUnit, $oldG), W::amountAccuracy()),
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
