<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Locations\LocationChangeHistory;
use App\Filament\Pages\Support\HasReadableWidth;
use App\Filament\Support\FormGrid;
use App\Filament\Support\LegacyOptions;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for modals/modalchangelocation.php: move the selected
 * barcodes (available = 0, user's branch) to a location, numbering the batch
 * and logging every move in tbl_location_change exactly like
 * ModalchangelocationController::store.
 *
 * @property-read Schema $form
 */
class ChangeLocation extends Page
{
    use HasReadableWidth;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Inventory Locations';

    protected static ?string $navigationLabel = 'Change Location';

    protected static ?string $title = 'Change Location';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'change-location';

    protected string $view = 'filament.pages.form-page';

    /** @var array<string, mixed> | null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        // Moving items between locations = location.edit (same as the classic Change Location modal).
        return LegacyAccess::can('location.edit');
    }

    public function mount(): void
    {
        $this->form->fill([]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('history')
                ->label('History')
                ->icon(Heroicon::OutlinedClock)
                ->color('warning')
                ->url(LocationChangeHistory::getUrl()),
        ];
    }

    /** Legacy getavailablestochangelocation(): available barcodes of the user's branch. */
    public static function barcodeQuery()
    {
        $query = DB::table('tbl_item_barcode')->where('available', 0);
        branch_scope($query, 'branch', Legacy::sessionBranch());

        return $query;
    }

    public static function optionLabel(object $row): string
    {
        return $row->barcode.' Item->'.fetchitemcode($row->item_id).' Location-> '.fetchlocationcode($row->location);
    }

    public function form(Schema $schema): Schema
    {
        $weightAccuracy = (int) cfg('weight_accuracy', 3);

        return $schema
            ->components([
                Form::make([
                    Section::make('Change Location')
                        ->gridContainer()
                        ->columns(FormGrid::COLUMNS)
                        ->schema([
                            Select::make('itemschangelocation')
                                ->label('Item(s)')
                                ->placeholder('Select Barcode')
                                ->multiple()
                                ->searchable()
                                ->getSearchResultsUsing(fn (string $search) => self::barcodeQuery()
                                    ->where('barcode', 'like', '%'.$search.'%')
                                    ->orderBy('id')->limit(50)->get()
                                    ->mapWithKeys(fn ($row) => [$row->id => self::optionLabel($row)])->all())
                                ->getOptionLabelsUsing(fn (array $values) => DB::table('tbl_item_barcode')->whereIn('id', $values)->get()
                                    ->mapWithKeys(fn ($row) => [$row->id => self::optionLabel($row)])->all())
                                ->required()
                                ->live()
                                ->columnSpan(FormGrid::WIDE),

                            Select::make('locationchangelocation')
                                ->label('Location')
                                ->options(fn () => LegacyOptions::locations() + [0 => 'Unspecified'])
                                ->placeholder('Select Location')
                                ->searchable()
                                ->required(),

                            Placeholder::make('totalgweightchangelocation')
                                ->label('Total Gross Weight')
                                ->content(fn (Get $get) => number_format(
                                    (float) DB::table('tbl_item_barcode')->whereIn('id', (array) $get('itemschangelocation'))->sum('gweight'),
                                    $weightAccuracy
                                ).' g'),

                            Placeholder::make('totalcountchangelocation')
                                ->label('Total Quantity')
                                ->content(fn (Get $get) => count((array) $get('itemschangelocation')).' Pc(s)'),
                        ]),
                ])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')->label('Save')->submit('form'),
                        ])->key('form-actions'),
                    ]),
            ])
            ->statePath('data');
    }

    /** ModalchangelocationController::store (savechangelocation) — returns the batch number used. */
    public static function changeLocation(array $items, int $newlocation): int
    {
        return DB::transaction(function () use ($items, $newlocation) {
            $batch = 1;

            $rowbatch = DB::table('tbl_location_change')->orderByDesc('batch')->limit(1)->first();
            if ($rowbatch) {
                $batch = (int) $rowbatch->batch + 1;
            }

            foreach ($items as $barcodeid) {
                $barcodeid = (int) $barcodeid;

                $rowoldlocation = DB::table('tbl_item_barcode')->where('id', $barcodeid)->first();
                if (! $rowoldlocation) {
                    continue;
                }

                if ($rowoldlocation->location != $newlocation) {
                    $oldlocation = $rowoldlocation->location;

                    $updated = DB::table('tbl_item_barcode')->where('id', $barcodeid)->update(['location' => $newlocation]);

                    if ($updated !== false) {
                        DB::table('tbl_location_change')->insert([
                            'batch' => $batch,
                            'date' => date('Y-m-d'),
                            'barcode' => $barcodeid,
                            'from_location' => $oldlocation,
                            'to_location' => $newlocation,
                            'creator' => Legacy::userId(),
                        ]);
                    }
                }
            }

            recordLocationChangeAudit($batch, 'Added', Legacy::userId());

            return $batch;
        });
    }

    public function save(): void
    {
        $data = $this->form->getState();

        self::changeLocation((array) ($data['itemschangelocation'] ?? []), (int) ($data['locationchangelocation'] ?? 0));

        Notification::make()->success()->title('Location changed')->send();
        $this->form->fill([]);
    }
}
