<?php

namespace App\Filament\Resources\MetalRevaluations\Pages;

use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Filament\Support\ClosingDateFields;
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
 * App\Filament\Pages\Barcodes\PrintBatch — $rows holds ONLY the three editable values per piece
 * (wire:model is deferred, so typing costs no round trip) while the read-only columns come from a
 * per-request cache keyed by the loaded id list.
 *
 * Saving stores a DRAFT and moves no stock; posting happens on the view page.
 */
class CreateMetalRevaluation extends Page
{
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

    /** Editable state, keyed by tbl_item_barcode.id: only the three inputs. */
    public array $rows = [];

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
                            Select::make('karat')
                                ->label('Karat')
                                ->placeholder('All karats')
                                ->options(fn () => array_combine(MetalRates::karats(), MetalRates::karats()))
                                ->afterStateUpdated(fn ($state) => $this->karat = (string) $state)
                                ->live(),

                            Select::make('itemId')
                                ->label('Item code')
                                ->placeholder('All items')
                                ->searchable()
                                ->options(fn () => DB::table('tbl_item')->where('barcodeable', 1)
                                    ->orderBy('item_code')->pluck('item_code', 'id')->all())
                                ->afterStateUpdated(fn ($state) => $this->itemId = (int) $state)
                                ->live(),

                            Select::make('location')
                                ->label('Location')
                                ->placeholder('All locations')
                                ->options(fn () => DB::table('tbl_location')->orderBy('code')->pluck('code', 'id')->all())
                                ->afterStateUpdated(fn ($state) => $this->location = (int) $state)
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

        $this->karat = trim((string) ($state['karat'] ?? ''));
        $this->itemId = (int) ($state['itemId'] ?? 0);
        $this->location = (int) ($state['location'] ?? 0);

        $this->rowCache = null;
        $this->rows = [];
        $this->loaded = true;

        if ($this->matchCount() > W::MAX_ROWS) {
            Notification::make()->warning()
                ->title('Too many pieces to load at once')
                ->body(number_format($this->matchCount()).' pieces match this filter, and at most '
                    .number_format(W::MAX_ROWS).' rows can be loaded at once. Narrow it by karat, item code or location.')
                ->send();

            return;
        }

        foreach ($this->loadedRows() as $row) {
            $this->rows[(int) $row->id] = ['new_gweight' => '', 'new_gweighttag' => '', 'new_amount' => ''];
        }
    }

    /** Step 4-6 happen in the browser; the writer recomputes everything server-side anyway. */
    public function save(?string $closingPassword = null): void
    {
        abort_unless(MetalRevaluationResource::permits('create'), 403);

        $state = $this->form->getState();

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

        $result = W::saveDraft($header, $this->rows, [], Legacy::userId());

        if ($result['over_cap']) {
            Notification::make()->warning()->title('Too many rows')
                ->body('At most '.number_format(W::MAX_ROWS).' rows can be saved at once.')->send();

            return;
        }

        if ($result['id'] === 0) {
            Notification::make()->warning()->title('Nothing to save')
                ->body($result['invalid'] === []
                    ? 'No row was changed, so nothing was saved.'
                    : 'No row was saved: a new gross weight of zero or less is a write-off, not a revaluation.')
                ->send();

            return;
        }

        $body = 'Draft saved with '.$result['lines'].' changed '.($result['lines'] === 1 ? 'row' : 'rows')
            .'. Stock is unchanged until it is approved and posted.';

        if ($result['invalid'] !== []) {
            $body .= ' '.count($result['invalid']).' row(s) were ignored for a zero or negative weight.';
        }

        Notification::make()->success()->title('Draft saved')->body($body)->send();

        $this->redirect(ViewMetalRevaluation::getUrl(['record' => $result['id']]), navigate: false);
    }

    public function matchCount(): int
    {
        return (int) $this->stockQuery()->count();
    }

    /**
     * The pieces a revaluation may touch. available / layaway / soldtoshopify must all be clear:
     * revaluing a sold piece would silently rewrite the making profit of a closed invoice, because
     * MakingPnlByBarcode reads the live barcode row. Deliberately NOT filtering `gweight != 0` the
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
     * (only $rows is serialised, which keeps it at three values per piece).
     *
     * @return array<int, object>
     */
    public function loadedRows(): array
    {
        if ($this->rowCache !== null) {
            return $this->rowCache;
        }

        if (! $this->loaded) {
            return $this->rowCache = [];
        }

        if ($this->matchCount() > W::MAX_ROWS) {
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

    public function weightAccuracy(): int
    {
        return W::weightAccuracy();
    }

    public function amountAccuracy(): int
    {
        return W::amountAccuracy();
    }

    public function branchName(): string
    {
        return fetchbranchname((int) $this->branch);
    }
}
