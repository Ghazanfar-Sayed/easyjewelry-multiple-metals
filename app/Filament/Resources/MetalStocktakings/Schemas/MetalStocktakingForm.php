<?php

namespace App\Filament\Resources\MetalStocktakings\Schemas;

use App\Filament\Resources\ExchangeMetals\Schemas\ExchangeMetalForm;
use App\Filament\Support\ExchangeMath;
use App\Models\MetalStocktaking;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * New / Edit Stocktaking form (legacy newstocktaking.php + editstocktaking.php).
 *
 * The page lists every unsold barcode of the branch (optionally one location) under "Missing";
 * scanning a barcode (single input: 6 digits, or a textarea + transfer button) moves it to
 * "Available"; unknown or already moved barcodes are reported as "Not Found/Duplicate". Totals of
 * quantity, gross and pure weight are shown for both lists and stored with the comma separated
 * barcode id lists (availableitems / missingitems longtext columns, "12,34,").
 *
 * The two id lists live on the page component ($availableIds / $missingIds, see
 * CreateMetalStocktaking / EditMetalStocktaking) so the form only carries the header fields.
 */
class MetalStocktakingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Stocktaking')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        Select::make('branch')
                            ->label('Branch')
                            ->options(fn () => ExchangeMetalForm::branchOptions())
                            ->default(fn () => ExchangeMetalForm::defaultBranch())
                            ->required()
                            ->native(false)
                            ->live()
                            ->disabled(fn (string $operation): bool => $operation === 'edit' || Legacy::branch() !== 0)
                            ->dehydrated()
                            ->afterStateUpdated(fn (Get $get, $livewire) => self::reload($get, $livewire)),

                        Select::make('location')
                            ->label('Location')
                            ->options(fn () => [0 => 'All locations'] + DB::table('tbl_location')->orderBy('code')->pluck('code', 'id')->all())
                            ->default(fn () => (int) request()->query('location', 0))
                            ->native(false)
                            ->searchable()
                            ->selectablePlaceholder(false)
                            ->live()
                            ->dehydrated(false)
                            ->visibleOn('create')
                            ->afterStateUpdated(fn (Get $get, $livewire) => self::reload($get, $livewire)),

                        TextEntry::make('stocktaking_number')
                            ->label('Stocktaking #')
                            ->state(fn (?MetalStocktaking $record) => $record?->getKey() ?? self::nextId())
                            ->weight('bold'),

                        DatePicker::make('date')
                            ->label('Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn () => date('Y-m-d'))
                            ->required(),
                    ]),

                Section::make('Barcodes')
                    ->description('Scan one barcode at a time, or paste a list and press Transfer.')
                    ->columns(['md' => 2])
                    ->components([
                        TextInput::make('scan_single')
                            ->label('Single Barcode')
                            ->placeholder('Single Barcode')
                            ->prefixIcon(Heroicon::OutlinedQrCode)
                            ->autocomplete(false)
                            ->dehydrated(false)
                            ->live(debounce: 300)
                            // A scanner sends Enter after the digits; Enter must not submit the form.
                            ->extraInputAttributes(['x-on:keydown.enter.prevent' => ''])
                            ->afterStateUpdated(function ($state, Set $set, $livewire) {
                                $digits = preg_replace('/[^0-9]/', '', (string) $state);
                                if (strlen($digits) !== 6) {
                                    return;
                                }
                                self::transfer([$digits], $livewire);
                                $set('scan_single', '');
                            }),

                        Textarea::make('scan_bulk')
                            ->label('Barcodes')
                            ->placeholder('One barcode per line (or separated by spaces / tabs)')
                            ->rows(4)
                            ->dehydrated(false),

                        Actions::make([
                            Action::make('transfer')
                                ->label('Transfer scanned barcodes')
                                ->icon(Heroicon::OutlinedCheck)
                                ->color('warning')
                                ->action(function (Get $get, Set $set, $livewire) {
                                    $values = preg_split('/\s+/', trim((string) $get('scan_bulk'))) ?: [];
                                    self::transfer(array_values(array_filter($values, fn ($v) => $v !== '')), $livewire);
                                    $set('scan_bulk', '');
                                }),
                        ])->key('scan_actions')->columnSpanFull(),
                    ]),

                Section::make('Items')
                    ->columns(['md' => 2])
                    ->components([
                        TextEntry::make('available_list')
                            ->label(fn ($livewire) => 'Available ('.count($livewire->availableIds).')')
                            ->color('success')
                            ->html()
                            ->state(fn ($livewire) => ExchangeMath::stocktakingListHtml($livewire->availableIds, 'green')),
                        TextEntry::make('missing_list')
                            ->label(fn ($livewire) => 'Missing ('.count($livewire->missingIds).')')
                            ->color('danger')
                            ->html()
                            ->state(fn ($livewire) => ExchangeMath::stocktakingListHtml($livewire->missingIds, 'red')),
                    ]),

                Section::make('Totals')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->components([
                        self::totalEntry('total_available_quantity', 'Total Available Quantity', 'availableIds', 'quantity', 'success'),
                        self::totalEntry('total_available_gweight', 'Total Available Gross Weight', 'availableIds', 'gweight', 'success'),
                        self::totalEntry('total_available_pweight', 'Total Available Pure Weight', 'availableIds', 'pweight', 'success'),
                        self::totalEntry('total_missing_quantity', 'Total Missing Quantity', 'missingIds', 'quantity', 'danger'),
                        self::totalEntry('total_missing_gweight', 'Total Missing Gross Weight', 'missingIds', 'gweight', 'danger'),
                        self::totalEntry('total_missing_pweight', 'Total Missing Pure Weight', 'missingIds', 'pweight', 'danger'),
                    ]),
            ]);
    }

    protected static function totalEntry(string $name, string $label, string $property, string $key, string $color): TextEntry
    {
        return TextEntry::make($name)
            ->label($label)
            ->weight('bold')
            ->color($color)
            ->state(function ($livewire) use ($property, $key) {
                $value = ExchangeMath::stocktakingTotals($livewire->{$property})[$key];

                return $key === 'quantity' ? (int) $value.' Pcs' : ExchangeMath::fmtWeight($value);
            });
    }

    /** newstocktaking.php: (re)load the unsold barcodes of the chosen branch / location as "missing". */
    public static function reload(Get $get, $livewire): void
    {
        $branch = (int) $get('branch');
        $livewire->availableIds = [];
        $livewire->missingIds = $branch > 0 ? ExchangeMath::stocktakingBarcodeIds($branch, (int) $get('location')) : [];
    }

    /**
     * Legacy transfer: a barcode's integer value is its tbl_item_barcode id (generatebarcode() zero-pads
     * the id); it moves from the missing list to the available list, anything else is reported.
     */
    public static function transfer(array $values, $livewire): void
    {
        $notFound = [];

        foreach ($values as $value) {
            $id = (int) preg_replace('/[^0-9]/', '', (string) $value);
            $pos = array_search($id, $livewire->missingIds, true);
            if ($id > 0 && $pos !== false) {
                array_splice($livewire->missingIds, $pos, 1);
                $livewire->availableIds[] = $id;
            } else {
                $notFound[] = (string) $value;
            }
        }

        if ($notFound !== []) {
            Notification::make()->warning()->title('Not Found/Duplicate')->body(implode(', ', $notFound))->persistent()->send();
        }
    }

    /** The columns the legacy save wrote (creator / branch are added by the pages). */
    public static function storedColumns(array $data, array $availableIds, array $missingIds): array
    {
        $available = ExchangeMath::stocktakingTotals($availableIds);
        $missing = ExchangeMath::stocktakingTotals($missingIds);

        return [
            'date' => todbdate($data['date'] ?? null, date('Y-m-d')),
            'availableitems' => ExchangeMath::idList($availableIds),
            'missingitems' => ExchangeMath::idList($missingIds),
            'totalavailablequantity' => $available['quantity'],
            'totalavailablegweight' => $available['gweight'],
            'totalavailablepweight' => $available['pweight'],
            'totalmissingquantity' => $missing['quantity'],
            'totalmissinggweight' => $missing['gweight'],
            'totalmissingpweight' => $missing['pweight'],
        ];
    }

    public static function nextId(): string
    {
        $row = DB::selectOne("SHOW TABLE STATUS LIKE 'tbl_metal_stocktaking'");

        return (string) ($row->Auto_increment ?? '');
    }
}
