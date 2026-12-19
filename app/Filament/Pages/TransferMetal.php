<?php

namespace App\Filament\Pages;

use App\Filament\Resources\TransferMetals\TransferMetalResource;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\LegacyOptions;
use App\Support\ClosingDate;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for modals/modaltransfermetal.php (one barcode or a
 * non-barcode quantity, from branch -> to branch) and
 * modals/modaltransfermetalmultiple.php (many barcodes at once), saved exactly
 * like ModaltransfermetalController; ModaltransfermetalmultipleController saves
 * through transferMultiple() here.
 *
 * Many barcodes are usually scanned, which a searchable Select cannot take: its search waits for the
 * server, so the scanner's Enter comes too early and the next code runs into this one. The scan box
 * adds each code as it is read (scanBarcode()); the Select lists and removes them.
 *
 * @property-read Schema $transferForm
 * @property-read Schema $multipleForm
 */
class TransferMetal extends Page
{
    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Transfers';

    protected static ?string $navigationLabel = 'Transfer Metal';

    protected static ?string $title = 'Transfer Metal';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'transfer-metal';

    protected string $view = 'filament.pages.transfer-metal';

    /** @var array<string, mixed> | null */
    public ?array $single = [];

    /** @var array<string, mixed> | null */
    public ?array $multiple = [];

    public static function canAccess(): bool
    {
        return LegacyAccess::can('transfer_metal.create');
    }

    public function mount(): void
    {
        $this->resetForms();
    }

    protected function resetForms(): void
    {
        $branch = Legacy::branch();

        $this->transferForm->fill([
            'transfermetaldate' => date('Y-m-d'),
            'frombranchtransfermetal' => $branch !== 0 ? $branch : null,
        ]);
        $this->multipleForm->fill([
            'transfermetalmultipledate' => date('Y-m-d'),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('list')
                ->label('View Transfers')
                ->icon(Heroicon::OutlinedEye)
                ->color('gray')
                ->url(TransferMetalResource::getUrl('index')),
        ];
    }

    /** Legacy .itemdetailsidtransfermetal change handler (ajaxedit type 7 / type 8). */
    public static function pickItem(?string $value, Set $set): void
    {
        $branch = Legacy::branch();

        if ($value === null || $value === '') {
            return;
        }

        if (str_starts_with($value, '00')) {
            $item = DB::table('tbl_item')->where('id', (int) substr($value, 2))->first();
            $set('typetransfermetal', 2);
            $set('itemidtransfermetal', $item?->id);
            $set('puritytransfermetal', $item?->actual_purity);
            $set('quantitytransfermetal', null);
            $set('gweighttransfermetal', null);
            $set('pweighttransfermetal', null);
            $set('frombranchtransfermetal', $branch !== 0 ? $branch : null);
            $set('tobranchtransfermetal', null);

            return;
        }

        $barcode = DB::table('tbl_item_barcode')->where('id', (int) $value)->first();
        $set('typetransfermetal', 1);
        $set('itemidtransfermetal', $barcode?->item_id);
        $set('frombranchtransfermetal', $barcode?->branch);
        $set('quantitytransfermetal', 1);
        $set('puritytransfermetal', $barcode?->purity);
        $set('gweighttransfermetal', $barcode?->gweight);
        $set('pweighttransfermetal', $barcode?->pweight);
        $set('tobranchtransfermetal', null);
    }

    public function transferForm(Schema $schema): Schema
    {
        $branch = Legacy::branch();
        $weightAccuracy = (int) cfg('weight_accuracy', 3);
        $isBarcode = fn (Get $get) => (int) $get('typetransfermetal') === 1;
        $recomputePureWeight = fn (Get $get, Set $set) => $set('pweighttransfermetal', round(
            (float) str_replace(',', '', (string) $get('puritytransfermetal')) * (float) str_replace(',', '', (string) $get('gweighttransfermetal')),
            $weightAccuracy
        ));

        return $schema
            ->components([
                Form::make([
                    Section::make('Transfer Metal')
                        ->description('One barcode, or a quantity of a non-barcode item (*code*), from one branch to another.')
                        ->columns(4)
                        ->schema([
                            Hidden::make('typetransfermetal'),
                            Hidden::make('itemidtransfermetal'),

                            DatePicker::make('transfermetaldate')->label('Date')
                                ->native(false)->displayFormat('d/m/Y')->default(date('Y-m-d'))->required(),

                            Select::make('itemdetailsidtransfermetal')
                                ->label('Item')
                                ->placeholder('Select Barcode')
                                ->searchable()
                                ->getSearchResultsUsing(function (string $search) use ($branch) {
                                    $items = array_filter(LegacyOptions::nonBarcodeItems(), fn ($label) => stripos($label, $search) !== false);

                                    return LegacyOptions::searchAvailableBarcodes($branch, $search) + $items;
                                })
                                ->getOptionLabelUsing(fn ($value) => str_starts_with((string) $value, '00')
                                    ? '*'.fetchitemcode((int) substr((string) $value, 2)).'*'
                                    : DB::table('tbl_item_barcode')->where('id', (int) $value)->value('barcode'))
                                ->required()
                                ->live()
                                ->afterStateUpdated(fn ($state, Set $set) => self::pickItem($state, $set))
                                ->columnSpan(3),

                            TextInput::make('quantitytransfermetal')->label('Quantity')
                                ->numeric()->integer()->minValue(0)->suffix('Pc(s)')
                                ->required()
                                ->readOnly($isBarcode),

                            TextInput::make('gweighttransfermetal')->label('Gross Weight')
                                ->numeric()->minValue(0)->step(1 / (10 ** $weightAccuracy))->suffix('g')
                                ->required()
                                ->readOnly($isBarcode)
                                ->live(onBlur: true)
                                ->afterStateUpdated($recomputePureWeight),

                            TextInput::make('puritytransfermetal')->label('Actual Purity')
                                ->numeric()->minValue(0)->step(1 / (10 ** $weightAccuracy))
                                ->required()
                                ->readOnly($isBarcode)
                                ->live(onBlur: true)
                                ->afterStateUpdated($recomputePureWeight),

                            TextInput::make('pweighttransfermetal')->label('Pure Weight')
                                ->numeric()->suffix('g')
                                ->readOnly()
                                ->dehydrated(),

                            Select::make('frombranchtransfermetal')->label('From')
                                ->options(fn () => LegacyOptions::userBranches())
                                ->placeholder('From')
                                ->required()
                                // a barcode fixes the source branch; branch users only have their own branch
                                ->disabled(fn (Get $get) => $isBarcode($get) || $branch !== 0)
                                ->dehydrated()
                                ->live()
                                ->columnSpan(2),

                            Select::make('tobranchtransfermetal')->label('To')
                                ->options(fn () => LegacyOptions::branches())
                                ->placeholder('To')
                                ->required()
                                ->live()
                                // legacy disabled Save while from == to
                                ->rule(fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                                    if ((string) $value === (string) $get('frombranchtransfermetal')) {
                                        $fail('The destination branch must differ from the source branch.');
                                    }
                                })
                                ->columnSpan(2),

                            ClosingDateFields::passwordField()->columnSpan(2),
                        ]),
                ])
                    ->id('transferForm')
                    ->livewireSubmitHandler('saveTransfer')
                    ->footer([
                        // PORT-ERA ADDITION: Save & Close (Enter / Ctrl+S) / Save & New (Ctrl+Shift+S), see saveButtons()
                        Actions::make($this->saveButtons('saveTransfer', 'transferForm'))->key('transfer-actions'),
                    ]),
            ])
            ->statePath('single');
    }

    public function multipleForm(Schema $schema): Schema
    {
        $branch = Legacy::branch();
        $weightAccuracy = (int) cfg('weight_accuracy', 3);

        return $schema
            ->components([
                Form::make([
                    Section::make('Transfer Multiple Barcodes')
                        ->description('Every selected barcode is transferred from its own branch to the destination branch.')
                        ->columns(4)
                        ->schema([
                            DatePicker::make('transfermetalmultipledate')->label('Date')
                                ->native(false)->displayFormat('d/m/Y')->default(date('Y-m-d'))->required(),

                            Select::make('tobranchtransfermetalmultiple')->label('To')
                                ->options(fn () => LegacyOptions::branches())
                                ->placeholder('To')
                                ->required(),

                            View::make('filament.pages.transfer-metal-scan')->columnSpan(2),

                            Select::make('itemdetailsidtransfermetalmultiple')
                                ->label('Item(s)')
                                ->placeholder('Select Barcode')
                                ->multiple()
                                ->searchable()
                                // the first ones when it opens, like the classic list
                                ->options(fn () => LegacyOptions::searchAvailableBarcodes($branch, ''))
                                ->getSearchResultsUsing(fn (string $search) => LegacyOptions::searchAvailableBarcodes($branch, $search))
                                ->getOptionLabelsUsing(fn (array $values) => DB::table('tbl_item_barcode')->whereIn('id', $values)->pluck('barcode', 'id')->all())
                                ->searchDebounce(200)
                                ->required()
                                ->live()
                                ->columnSpanFull(),

                            Placeholder::make('totalgweighttransfermetalmultiple')
                                ->label('Total Gross Weight')
                                ->content(fn (Get $get) => number_format(
                                    (float) DB::table('tbl_item_barcode')->whereIn('id', (array) $get('itemdetailsidtransfermetalmultiple'))->sum('gweight'),
                                    $weightAccuracy
                                ).' g'),

                            Placeholder::make('totalcount')
                                ->label('Total Quantity')
                                ->content(fn (Get $get) => count((array) $get('itemdetailsidtransfermetalmultiple')).' Pc(s)'),

                            ClosingDateFields::passwordField()->columnSpan(2),
                        ]),
                ])
                    ->id('multipleForm')
                    ->livewireSubmitHandler('saveMultiple')
                    ->footer([
                        Actions::make($this->saveButtons('saveMultiple', 'multipleForm'))->key('multiple-actions'),
                    ]),
            ])
            ->statePath('multiple');
    }

    /**
     * PORT-ERA ADDITION: the two buttons of a form (Quickbook style, App\Support\SaveAndNew on the Classic side):
     *  - Save & Close: the form's submit (also Enter), saves and goes on to the transfer list;
     *  - Save & New: saves, notifies with a link to the list, and leaves this form empty for the next one.
     * Ctrl+S / Ctrl+Shift+S click the button of the form being typed in (data-save-and, filament/pages/transfer-metal).
     *
     * @return list<Action>
     */
    protected function saveButtons(string $method, string $form): array
    {
        return [
            Action::make($method)->label('Save & Close')->color('gray')->submit($form)
                ->extraAttributes(['data-save-and' => 'close', 'title' => 'Save and go on to the transfer list (Ctrl+S)']),
            Action::make($method.'New')->label('Save & New')
                ->action(fn () => $this->{$method}(true))
                ->extraAttributes(['data-save-and' => 'new', 'title' => 'Save and start the next transfer (Ctrl+Shift+S)']),
        ];
    }

    /** PORT-ERA ADDITION: "View list" (the transfers) on a saved notification (no transfer has a printable page of its own). */
    protected static function listLink(): Action
    {
        return Action::make('viewSaved')->label('View list')->url(TransferMetalResource::getUrl('index'), shouldOpenInNewTab: true)->button()->size('sm');
    }

    /** ModaltransfermetalController::store (savetransfermetal) */
    public static function transfer(array $data): int
    {
        return DB::transaction(function () use ($data) {
            $type = (int) ($data['typetransfermetal'] ?? 0);
            $itemid = (int) ($data['itemidtransfermetal'] ?? 0);
            $itemdetailsid = (int) ($data['itemdetailsidtransfermetal'] ?? 0);
            $frombranch = (int) ($data['frombranchtransfermetal'] ?? 0);
            $tobranch = (int) ($data['tobranchtransfermetal'] ?? 0);
            $quantity = (float) ($data['quantitytransfermetal'] ?? 0);
            $gweight = (float) ($data['gweighttransfermetal'] ?? 0);
            $purity = (float) ($data['puritytransfermetal'] ?? 0);
            $pweight = (float) ($data['pweighttransfermetal'] ?? 0);

            // legacy: (int) "00<item id>" — a non-barcode pick stores the item id here too
            $transfer_id = DB::table('tbl_transfer_metal')->insertGetId([
                'type' => $type,
                'date' => todbdate($data['transfermetaldate'] ?? null, '1970-01-01'),
                'item_id' => $itemid,
                'item_details_id' => $itemdetailsid,
                'from_branch' => $frombranch,
                'to_branch' => $tobranch,
                'quantity' => $quantity,
                'gweight' => $gweight,
                'purity' => $purity,
                'pweight' => $pweight,
                'creator' => Legacy::userId(),
            ]);

            if ($type === 1) {
                self::moveBarcode($itemdetailsid, $transfer_id, $tobranch);
            } elseif ($type === 2) {
                $check1 = DB::table('tbl_item_nonbarcode')->where('item_id', $itemid)->where('branch', $tobranch)->count();
                $check2 = DB::table('tbl_item_nonbarcode')->where('item_id', $itemid)->where('branch', $frombranch)->count();

                // tbl_transfer_metal carries no making columns, so the value has to travel with
                // the weight: the rate prevailing in the SOURCE branch is what arrives in the
                // destination. Read before anything moves, otherwise the two branch valuations
                // drift apart every time non-barcoded stock is transferred.
                $rate = fetchnonbarcodemakingrate($itemid, $frombranch);

                if ($check1 == 1 && $check2 == 1) {
                    DB::update(
                        'update tbl_item_nonbarcode set rem_qty = rem_qty - ?, rem_gweight = rem_gweight - ?, rem_pweight = rem_pweight - ? where item_id = ? and branch = ?',
                        [$quantity, $gweight, $pweight, $itemid, $frombranch]
                    );
                    // stock leaves the source at the prevailing rate, so the source rate is left
                    // alone; the destination blends the arriving rate in
                    nonbarcode_blend_rate($itemid, $tobranch, (float) $gweight, $rate);
                    DB::update(
                        'update tbl_item_nonbarcode set rem_qty = rem_qty + ?, rem_gweight = rem_gweight + ?, rem_pweight = rem_pweight + ? where item_id = ? and branch = ?',
                        [$quantity, $gweight, $pweight, $itemid, $tobranch]
                    );
                } elseif ($check1 == 1) {
                    DB::table('tbl_item_nonbarcode')->insert([
                        'item_id' => $itemid,
                        'rem_qty' => -1 * $quantity,
                        'rem_gweight' => -1 * $gweight,
                        'rem_pweight' => -1 * $pweight,
                        'unitmaking' => $rate,
                        'branch' => $frombranch,
                    ]);
                } elseif ($check2 == 1) {
                    DB::table('tbl_item_nonbarcode')->insert([
                        'item_id' => $itemid,
                        'rem_qty' => $quantity,
                        'rem_gweight' => $gweight,
                        'rem_pweight' => $pweight,
                        'unitmaking' => $rate,
                        'branch' => $tobranch,
                    ]);
                }
            }

            recordTransferMetalAudit($transfer_id, 'Added', Legacy::userId());

            return $transfer_id;
        });
    }

    /** Legacy: mark the source barcode out (out_type 5, available 1) and copy it into the destination branch (in_type 5). */
    protected static function moveBarcode(int $itemdetailsid, int $transfer_id, int $tobranch): void
    {
        DB::table('tbl_item_barcode')->where('id', $itemdetailsid)->update([
            'out_type' => 5,
            'out_ref_id' => $transfer_id,
            'out_ref_details_id' => $transfer_id,
        ]);
        DB::table('tbl_item_barcode')->where('id', $itemdetailsid)->update(['available' => 1]);

        $rowitembarcode = DB::table('tbl_item_barcode')->where('id', $itemdetailsid)->first();

        DB::table('tbl_item_barcode')->insert([
            'in_type' => 5,
            'in_ref_id' => $transfer_id,
            'in_ref_details_id' => $transfer_id,
            'item_id' => $rowitembarcode->item_id ?? null,
            'description' => $rowitembarcode->description ?? null,
            'purity' => $rowitembarcode->purity ?? null,
            'gweight' => $rowitembarcode->gweight ?? null,
            'gweighttag' => $rowitembarcode->gweighttag ?? null,
            'remarks' => $rowitembarcode->remarks ?? null,
            'location' => $rowitembarcode->location ?? null,
            'pweight' => $rowitembarcode->pweight ?? null,
            'unitmaking' => $rowitembarcode->unitmaking ?? null,
            // the piece's stones travel with it (App\Support\Stones)
            'stone_weight' => $rowitembarcode->stone_weight ?? 0,
            'stone_value' => $rowitembarcode->stone_value ?? 0,
            'branch' => $tobranch,
            'barcode' => $rowitembarcode->barcode ?? null,
        ]);
    }

    /**
     * savetransfermetalmultiple of both UIs. A barcode that cannot go is left out and reported: one no
     * longer in stock (the list on the page may be old), and one already in the destination, which
     * would "transfer" it into its own branch.
     *
     * @return array{created: list<int>, sameBranch: list<string>, notInStock: list<string>} the transfer ids, the barcodes left out
     */
    public static function transferMultiple(array $ids, int $tobranch, ?string $date): array
    {
        $date = todbdate($date, '1970-01-01');

        return DB::transaction(function () use ($ids, $tobranch, $date) {
            $created = [];
            $sameBranch = [];
            $notInStock = [];

            foreach (array_unique(array_map('intval', $ids)) as $detailsid) {
                $rowitembarcode = DB::table('tbl_item_barcode')->where('id', $detailsid)->first();

                if (! $rowitembarcode || (int) $rowitembarcode->available !== 0 || (int) $rowitembarcode->layaway !== 0 || (int) $rowitembarcode->soldtoshopify !== 0) {
                    $notInStock[] = (string) ($rowitembarcode->barcode ?? '#'.$detailsid);
                } elseif ((int) $rowitembarcode->branch === $tobranch) {
                    $sameBranch[] = (string) $rowitembarcode->barcode;
                } else {
                    $transfer_id = DB::table('tbl_transfer_metal')->insertGetId([
                        'type' => 1,
                        'date' => $date,
                        'item_id' => $rowitembarcode->item_id,
                        'item_details_id' => $detailsid,
                        'from_branch' => $rowitembarcode->branch,
                        'to_branch' => $tobranch,
                        'quantity' => 1,
                        'gweight' => $rowitembarcode->gweight,
                        'purity' => $rowitembarcode->purity,
                        'pweight' => $rowitembarcode->pweight,
                        'creator' => Legacy::userId(),
                    ]);

                    self::moveBarcode($detailsid, $transfer_id, $tobranch);
                    recordTransferMetalAudit($transfer_id, 'Added', Legacy::userId());
                    $created[] = $transfer_id;
                }
            }

            return compact('created', 'sameBranch', 'notInStock');
        });
    }

    /**
     * What a multiple transfer tells the user, in both UIs.
     *
     * @return array{0: string, 1: string, 2: string} title, text, icon (success / warning / error)
     */
    public static function multipleOutcome(array $result, int $tobranch): array
    {
        $to = (string) fetchbranchname($tobranch);
        $count = count($result['created']);

        $lines = $count > 0 ? ['To '.$to.'.'] : [];
        if ($result['sameBranch'] !== []) {
            $lines[] = 'Already in '.$to.': '.implode(', ', $result['sameBranch']).'.';
        }
        if ($result['notInStock'] !== []) {
            $lines[] = 'Not in stock any more: '.implode(', ', $result['notInStock']).'.';
        }

        return [
            $count > 0 ? $count.' barcode(s) transferred' : 'Nothing was transferred',
            implode(' ', $lines),
            match (true) {
                $count === 0 => 'error',
                count($lines) > 1 => 'warning',
                default => 'success',
            },
        ];
    }

    /** The scan box: a barcode read or typed, added to the list as it comes. */
    public function scanBarcode(string $code): void
    {
        $code = trim($code);
        if ($code === '') {
            return;
        }

        $selected = array_map('intval', (array) ($this->multiple['itemdetailsidtransfermetalmultiple'] ?? []));
        // a barcode number can be on more than one row, though one piece in stock is the usual case
        $found = LegacyOptions::availableBarcodeQuery(Legacy::branch())->where('barcode', $code)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $next = array_values(array_diff($found, $selected));

        if ($found === []) {
            Notification::make()->danger()->title('Barcode '.$code.' not found')->body('It is not in stock here, or is on layaway or Shopify.')->send();

            return;
        }

        if ($next === []) {
            Notification::make()->warning()->title('Barcode '.$code.' is already on the list')->send();

            return;
        }

        $this->multiple['itemdetailsidtransfermetalmultiple'] = array_map('strval', [...$selected, $next[0]]);
    }

    /** $andNew: Save & New (stay, empty form), otherwise Save & Close (on to the list). */
    public function saveTransfer(bool $andNew = false): void
    {
        $data = $this->transferForm->getState();

        if (! in_array((int) ($data['typetransfermetal'] ?? 0), [1, 2], true)) {
            Notification::make()->danger()->title('Select an item first')->send();

            return;
        }

        // legacy validatepermission(): a branch user cannot move stock out of another branch
        validatepermission(Legacy::sessionBranch(), (int) ($data['frombranchtransfermetal'] ?? 0));

        // closing date: closed when either branch is
        $branches = [(int) ($data['frombranchtransfermetal'] ?? 0), (int) ($data['tobranchtransfermetal'] ?? 0)];
        if (! ClosingDateFields::authorize(ClosingDate::at($data['transfermetaldate'] ?? null, $branches), $data['closing_password'] ?? null)) {
            return;
        }

        // App\Support\Metal: the receiving branch must trade the item's metal
        if (($untraded = Metal::untradedItems($data['tobranchtransfermetal'] ?? null, [$data['itemidtransfermetal'] ?? null])) !== []) {
            Notification::make()->danger()->title(Metal::untradedMessage($data['tobranchtransfermetal'] ?? null, $untraded))->send();

            return;
        }

        $transferId = self::transfer($data);

        $this->resetForms();

        if ($andNew) {
            Notification::make()->success()->title('Metal transfer #'.$transferId.' saved')->actions([self::listLink()])->send();

            return;
        }

        Notification::make()->success()->title('Metal transferred')->send();
        $this->redirect(TransferMetalResource::getUrl('index'));
    }

    /** $andNew: Save & New (stay, empty form), otherwise Save & Close (on to the list once something went). */
    public function saveMultiple(bool $andNew = false): void
    {
        $data = $this->multipleForm->getState();

        // closing date: each barcode's own branch and the destination
        $ids = array_map('intval', (array) ($data['itemdetailsidtransfermetalmultiple'] ?? []));
        $branches = DB::table('tbl_item_barcode')->whereIn('id', $ids)->pluck('branch')->map(fn ($b) => (int) $b)->all();
        $branches[] = (int) ($data['tobranchtransfermetalmultiple'] ?? 0);
        if (! ClosingDateFields::authorize(ClosingDate::at($data['transfermetalmultipledate'] ?? null, array_unique($branches)), $data['closing_password'] ?? null)) {
            return;
        }

        $tobranch = (int) ($data['tobranchtransfermetalmultiple'] ?? 0);

        // App\Support\Metal: the receiving branch must trade the metal of every barcode
        $itemIds = DB::table('tbl_item_barcode')->whereIn('id', $ids)->pluck('item_id')->all();
        if (($untraded = Metal::untradedItems($tobranch, $itemIds)) !== []) {
            Notification::make()->danger()->title(Metal::untradedMessage($tobranch, $untraded))->send();

            return;
        }

        $result = self::transferMultiple(
            (array) ($data['itemdetailsidtransfermetalmultiple'] ?? []),
            $tobranch,
            $data['transfermetalmultipledate'] ?? null
        );

        [$title, $text, $icon] = self::multipleOutcome($result, $tobranch);

        Notification::make()->status($icon === 'error' ? 'danger' : $icon)->title($title)->body($text)
            ->actions($andNew && $result['created'] !== [] ? [self::listLink()] : [])
            ->send();

        // keep the form while nothing went: the user has to change the destination or the list
        if ($result['created'] !== []) {
            $this->resetForms();

            if (! $andNew) {
                $this->redirect(TransferMetalResource::getUrl('index'));
            }
        }
    }
}
