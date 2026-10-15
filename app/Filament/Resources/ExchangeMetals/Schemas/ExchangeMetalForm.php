<?php

namespace App\Filament\Resources\ExchangeMetals\Schemas;

use App\Filament\Support\ExchangeItemPicker;
use App\Filament\Support\ExchangeMath;
use App\Models\ExchangeMetal;
use App\Support\Legacy;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Exchange Metal entry / edit form (legacy exchangemetal.php + editexchangemetal.php +
 * modals/modalentersubdetails.php).
 *
 * Legacy behaviours reproduced:
 *  - branch from ?branch= (create) or the record (edit); a branch user cannot pick another branch;
 *  - Exchange # = next auto-increment (create) / id (edit); date defaults to today; memo;
 *  - line item picker = getavailableitems($branch, 1): barcodes (type forced to "From", every input
 *    read-only, duplicates rejected with "Item Already Selected"), barcodeable item codes (type forced
 *    to "To", quantity >= 1, pieces entered per barcode to create) and non-barcode items;
 *  - pure weight = gross x purity, total making = unit making x gross, unit making = total / gross;
 *  - the "Next" button only enabled with at least one From and one To line;
 *  - totals in / out of making, gross and pure weight;
 *  - "Set party" (ajaxsetpartymetalexchange) as a party select on the edit form.
 */
class ExchangeMetalForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Exchange Metal')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        Select::make('branch')
                            ->label('Branch')
                            ->options(fn () => self::branchOptions())
                            ->default(fn () => self::defaultBranch())
                            ->required()
                            ->native(false)
                            ->live()
                            // Legacy: the branch is fixed by the session (or ?branch=) and read-only on edit.
                            ->disabled(fn (string $operation): bool => $operation === 'edit' || Legacy::branch() !== 0)
                            ->dehydrated()
                            ->afterStateUpdated(fn (Set $set) => $set('lines', [])),

                        TextEntry::make('exchange_number')
                            ->label('Exchange #')
                            ->state(fn (?ExchangeMetal $record) => $record?->getKey() ?? self::nextId())
                            ->weight('bold'),

                        DatePicker::make('date')
                            ->label('Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(fn () => date('Y-m-d'))
                            ->required(),

                        TextInput::make('memo')
                            ->label('Memo')
                            ->maxLength(2000),

                        Select::make('party')
                            ->label('Party')
                            ->placeholder('Select Party')
                            ->searchable()
                            ->native(false)
                            ->options(fn () => self::partyOptions(''))
                            ->getSearchResultsUsing(fn (string $search) => self::partyOptions($search))
                            ->getOptionLabelUsing(fn ($value) => self::partyLabel($value))
                            ->helperText('Legacy "set party" (opened from the In P.Weight cell of the list).')
                            ->visibleOn('edit')
                            ->columnSpan(['md' => 2, 'xl' => 2]),
                    ]),

                Section::make('Items')
                    ->components([
                        self::lines(),
                    ]),

                Section::make('Totals')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->components([
                        self::totalEntry('total_making_in', 'Total Making In', ExchangeMath::TYPE_IN, 'making'),
                        self::totalEntry('total_gweight_in', 'Total Gross Weight In', ExchangeMath::TYPE_IN, 'gweight'),
                        self::totalEntry('total_pweight_in', 'Total Pure Weight In', ExchangeMath::TYPE_IN, 'pweight'),
                        self::totalEntry('total_making_out', 'Total Making Out', ExchangeMath::TYPE_OUT, 'making'),
                        self::totalEntry('total_gweight_out', 'Total Gross Weight Out', ExchangeMath::TYPE_OUT, 'gweight'),
                        self::totalEntry('total_pweight_out', 'Total Pure Weight Out', ExchangeMath::TYPE_OUT, 'pweight'),
                    ]),
            ]);
    }

    /** The exchangemetal.php item table as a repeater (one row = one tbl_exchange_metal_details row). */
    public static function lines(): Repeater
    {
        $weightStep = 1 / (10 ** ExchangeMath::weightAccuracy());
        $amountStep = 1 / (10 ** ExchangeMath::amountAccuracy());
        $readOnly = fn (Get $get): bool => ExchangeItemPicker::isBarcodeOutLine($get);

        return Repeater::make('lines')
            ->hiddenLabel()
            ->defaultItems(0)
            ->addActionLabel('Add item')
            ->cloneable() // legacy "duplicate last row" button
            ->reorderable(false)
            ->columns(['md' => 4, 'xl' => 12])
            ->itemLabel(fn (array $state): ?string => ExchangeItemPicker::label($state['item'] ?? null))
            ->schema([
                ExchangeItemPicker::exchangeSelect()->columnSpan(['md' => 2, 'xl' => 3]),

                TextInput::make('description')
                    ->label('Description')
                    ->required()
                    ->maxLength(1000)
                    ->readOnly($readOnly)
                    ->columnSpan(['md' => 2, 'xl' => 3]),

                TextInput::make('purity')
                    ->label('Purity')
                    ->numeric()
                    ->minValue(0)
                    ->step($weightStep)
                    ->required()
                    ->readOnly($readOnly)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('pweight', ExchangeMath::pureWeight($get('gweight'), $state))),

                TextInput::make('quantity')
                    ->label('Quantity')
                    ->numeric()
                    ->integer()
                    ->minValue(fn (Get $get) => (int) $get('barcodeable') === 1 ? 1 : 0)
                    ->required()
                    ->readOnly($readOnly)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        if ((int) $get('barcodeable') === 1 && (int) $get('type') === ExchangeMath::TYPE_IN) {
                            $set('pieces', ExchangeMath::resizePieces($get('pieces'), (int) ExchangeMath::num($state), $get('gweight')));
                        }
                    }),

                TextInput::make('gweight')
                    ->label('Gross Weight')
                    ->numeric()
                    ->minValue(0)
                    ->step($weightStep)
                    ->required()
                    ->readOnly($readOnly)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        $set('pweight', ExchangeMath::pureWeight($state, $get('purity')));
                        $set('totalmaking', ExchangeMath::totalMaking($get('unitmaking'), $state));
                        if ((int) $get('barcodeable') === 1 && (int) $get('type') === ExchangeMath::TYPE_IN && (int) ExchangeMath::num($get('quantity')) === 1) {
                            $set('pieces', ExchangeMath::resizePieces($get('pieces'), 1, $state));
                        }
                    }),

                TextInput::make('pweight')
                    ->label('Pure Weight')
                    ->numeric()
                    ->step($weightStep)
                    ->readOnly()
                    ->dehydrated(),

                TextInput::make('unitmaking')
                    ->label('Unit Making')
                    ->numeric()
                    ->step($amountStep)
                    ->required()
                    ->readOnly($readOnly)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('totalmaking', ExchangeMath::totalMaking($state, $get('gweight')))),

                TextInput::make('totalmaking')
                    ->label('Total Making')
                    ->numeric()
                    ->step($amountStep)
                    ->required()
                    ->readOnly($readOnly)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('unitmaking', ExchangeMath::unitMaking($state, $get('gweight')))),

                Select::make('type')
                    ->label('Type')
                    ->placeholder('Select Type')
                    ->options([ExchangeMath::TYPE_OUT => 'From', ExchangeMath::TYPE_IN => 'To'])
                    ->required()
                    ->native(false)
                    ->live()
                    // Barcode rows are always "From", barcodeable item codes always "To" (legacy locked the select).
                    ->disabled(fn (Get $get): bool => (int) $get('barcodeable') === 1)
                    ->dehydrated()
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        if ((int) $get('barcodeable') === 1 && (int) $state === ExchangeMath::TYPE_IN) {
                            $set('pieces', ExchangeMath::resizePieces($get('pieces'), (int) ExchangeMath::num($get('quantity')), $get('gweight')));
                        }
                    }),

                Hidden::make('item_id')->default(0),
                Hidden::make('barcodeable')->default(0),
                Hidden::make('item_details_id')->default(0),

                ExchangeItemPicker::pieces()
                    ->visible(fn (Get $get): bool => (int) $get('barcodeable') === 1 && (int) $get('type') === ExchangeMath::TYPE_IN)
                    ->columnSpanFull(),

                ExchangeItemPicker::piecesTotal()
                    ->visible(fn (Get $get): bool => (int) $get('barcodeable') === 1 && (int) $get('type') === ExchangeMath::TYPE_IN)
                    ->columnSpanFull(),
            ]);
    }

    protected static function totalEntry(string $name, string $label, int $type, string $key): TextEntry
    {
        return TextEntry::make($name)
            ->label($label)
            ->weight('bold')
            ->color($type === ExchangeMath::TYPE_IN ? 'success' : 'danger')
            ->state(function (Get $get) use ($type, $key) {
                $value = ExchangeMath::exchangeTotals($get('lines'))[$type][$key];

                return $key === 'making' ? ExchangeMath::fmtAmount($value) : ExchangeMath::fmtWeight($value);
            });
    }

    /**
     * Server-side checks that replaced the legacy JavaScript guards: at least one From and one To
     * line (validatebutton), an item on every line, no barcode used twice, and for every "To" line of
     * a barcodeable item exactly `quantity` pieces (the sub-details modal created one row per piece).
     * Also enforces validatepermission() for the branch.
     */
    public static function validate(array $data): void
    {
        $errors = [];
        $branch = (int) ($data['branch'] ?? 0);

        if ($branch === 0) {
            $errors['data.branch'] = 'Please choose a branch.';
        } elseif (Legacy::branch() !== 0 && $branch !== Legacy::branch()) {
            $errors['data.branch'] = 'You cannot use another branch.';
        }

        $lines = array_values((array) ($data['lines'] ?? []));
        $from = 0;
        $to = 0;
        $barcodes = [];

        foreach ($lines as $i => $line) {
            $n = $i + 1;
            $parsed = ExchangeItemPicker::parse($line['item'] ?? null);
            if (! $parsed || (int) ($line['item_id'] ?? 0) === 0) {
                $errors['data.lines'] = 'Line '.$n.': please select an item.';

                continue;
            }
            $type = (int) ($line['type'] ?? 0);
            if ($type === ExchangeMath::TYPE_OUT) {
                $from++;
            } elseif ($type === ExchangeMath::TYPE_IN) {
                $to++;
            } else {
                $errors['data.lines'] = 'Line '.$n.': please select a type.';
            }

            if ((int) ($line['barcodeable'] ?? 0) === 1) {
                if ($type === ExchangeMath::TYPE_OUT) {
                    $barcodeId = (int) ($line['item_details_id'] ?? 0);
                    if (in_array($barcodeId, $barcodes, true)) {
                        $errors['data.lines'] = 'Line '.$n.': Item Already Selected.';
                    }
                    $barcodes[] = $barcodeId;
                } elseif ($type === ExchangeMath::TYPE_IN) {
                    $qty = (int) ExchangeMath::num($line['quantity'] ?? 0);
                    if ($qty < 1) {
                        $errors['data.lines'] = 'Line '.$n.': quantity must be at least 1 for a barcodeable item.';
                    } elseif (count((array) ($line['pieces'] ?? [])) !== $qty) {
                        $errors['data.lines'] = 'Line '.$n.': enter the details of every piece ('.$qty.' expected).';
                    }
                }
            }
        }

        if ($lines === []) {
            $errors['data.lines'] = 'Please add at least one item.';
        } elseif ($from === 0 || $to === 0) {
            $errors['data.lines'] = $errors['data.lines'] ?? 'An exchange needs at least one "From" line and one "To" line.';
        }

        if ($errors !== []) {
            Notification::make()->danger()->title('Please try again !')->body(implode(' ', $errors))->send();

            throw ValidationException::withMessages($errors);
        }
    }

    public static function branchOptions(): array
    {
        if (Legacy::branch() === 0) {
            return DB::table('tbl_branch')->orderBy('id')->pluck('name', 'id')->all();
        }

        return [Legacy::branch() => (string) fetchbranchname(Legacy::branch())];
    }

    /** ?branch= from the list button (legacy sidebar link), otherwise the session branch (0 = choose). */
    public static function defaultBranch(): ?int
    {
        if (Legacy::branch() !== 0) {
            return Legacy::branch();
        }
        $branch = (int) request()->query('branch', 0);

        return $branch > 0 ? $branch : null;
    }

    public static function nextId(): string
    {
        $row = DB::selectOne("SHOW TABLE STATUS LIKE 'tbl_exchange_metal'");

        return (string) ($row->Auto_increment ?? '');
    }

    /** fetchselectparty($_SESSION['branch']) - party name + contact number, branch scoped. */
    public static function partyOptions(string $search, int $limit = 50): array
    {
        $query = DB::table('tbl_party');
        Legacy::scope($query, 'branch', Legacy::sessionBranch());
        if (trim($search) !== '') {
            $query->where(fn ($q) => $q->where('party_name', 'like', '%'.trim($search).'%')->orWhere('contact_number', 'like', '%'.trim($search).'%'));
        }

        $options = [];
        foreach ($query->orderBy('party_name')->limit($limit)->get(['id', 'party_name', 'contact_number']) as $row) {
            $options[$row->id] = trim($row->party_name.' '.$row->contact_number);
        }

        return $options;
    }

    public static function partyLabel(mixed $value): ?string
    {
        $row = DB::table('tbl_party')->where('id', (int) $value)->first(['party_name', 'contact_number']);

        return $row ? trim($row->party_name.' '.$row->contact_number) : null;
    }
}
