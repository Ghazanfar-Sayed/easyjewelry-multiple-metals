<?php

namespace App\Filament\Support;

use App\Support\Legacy;
use App\Support\Metal;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\DB;

/**
 * Item pickers for the Metal Exchange / Metal Opening line repeaters and the "pieces" repeater
 * that replaces modals/modalentersubdetails.php.
 *
 * Exchange picker values keep the legacy getavailableitems() encoding so the ajaxedit branches of
 * the old JavaScript map 1:1:
 *   "<id>"     a barcode (tbl_item_barcode.id) - leaves stock, line type forced to 1 (From)
 *   "0<id>"    a barcodeable item code           - new barcodes, line type forced to 2 (To)
 *   "00<id>"   a non-barcode item                 - type chosen by the user
 */
class ExchangeItemPicker
{
    public const KIND_BARCODE = 'barcode';

    public const KIND_ITEM = 'item';

    public const KIND_NONBARCODE = 'nonbarcode';

    /** @return array{0:string,1:int}|null [kind, id] */
    public static function parse(mixed $value): ?array
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (str_starts_with($value, '00')) {
            return [self::KIND_NONBARCODE, (int) substr($value, 2)];
        }
        if (str_starts_with($value, '0')) {
            return [self::KIND_ITEM, (int) substr($value, 1)];
        }

        return [self::KIND_BARCODE, (int) $value];
    }

    public static function encode(string $kind, int $id): string
    {
        return match ($kind) {
            self::KIND_NONBARCODE => '00'.$id,
            self::KIND_ITEM => '0'.$id,
            default => (string) $id,
        };
    }

    /** Option label in the legacy style: barcode, ".CODE." (barcodeable item), "*CODE*" (non-barcode). */
    public static function label(mixed $value): ?string
    {
        $parsed = self::parse($value);
        if (! $parsed) {
            return null;
        }
        [$kind, $id] = $parsed;

        if ($kind === self::KIND_BARCODE) {
            $row = DB::table('tbl_item_barcode')->where('id', $id)->first(['barcode', 'description', 'gweight']);

            return $row ? $row->barcode.' - '.$row->description.' ('.number_format((float) $row->gweight, ExchangeMath::weightAccuracy()).' g)' : null;
        }

        $code = DB::table('tbl_item')->where('id', $id)->value('item_code');
        if ($code === null) {
            return null;
        }

        return $kind === self::KIND_ITEM ? '.'.$code.'.' : '*'.$code.'*';
    }

    /**
     * getavailableitems($branch, 1) / getavailableitemseditexchange($branch, $id) as search results.
     * $editExchangeId switches to the edit page's query (barcodes created by this exchange excluded,
     * barcodes it took out included).
     */
    public static function exchangeSearch(string $search, int|string|null $branch, ?int $editExchangeId = null, int $limit = 50): array
    {
        $search = trim($search);
        $options = [];

        $barcodes = DB::table('tbl_item_barcode')->where('gweight', '!=', 0)->where('available', 0);
        if ($editExchangeId) {
            $barcodes->where(fn ($q) => $q->where('in_type', '!=', ExchangeMath::EXCHANGE_IN_TYPE)->orWhere('in_ref_id', '!=', $editExchangeId));
        } else {
            $barcodes->where('layaway', 0)->where('soldtoshopify', 0);
        }
        Legacy::scope($barcodes, 'branch', $branch);
        // added after the port: only the metals the branch trades (App\Support\Metal)
        if (($traded = Metal::tradedItemIds($branch)) !== null) {
            $barcodes->whereIn('item_id', $traded);
        }
        if ($search !== '') {
            $barcodes->where(fn ($q) => $q->where('barcode', 'like', '%'.$search.'%')->orWhere('description', 'like', '%'.$search.'%'));
        }
        foreach ($barcodes->orderBy('id')->limit($limit)->get(['id', 'barcode', 'description', 'gweight']) as $row) {
            $options[(string) $row->id] = $row->barcode.' - '.$row->description.' ('.number_format((float) $row->gweight, ExchangeMath::weightAccuracy()).' g)';
        }

        if ($editExchangeId) {
            $taken = DB::table('tbl_exchange_metal_details as d')->join('tbl_item_barcode as b', 'b.id', '=', 'd.item_details_id')
                ->where('d.exchange_metal_id', $editExchangeId)->where('d.type', ExchangeMath::TYPE_OUT)
                ->get(['b.id', 'b.barcode', 'b.description', 'b.gweight']);
            foreach ($taken as $row) {
                $options[(string) $row->id] = $row->barcode.' - '.$row->description.' ('.number_format((float) $row->gweight, ExchangeMath::weightAccuracy()).' g)';
            }
        }

        $items = Metal::whereTraded(DB::table('tbl_item')->whereIn('barcodeable', [1, 2]), $branch);
        if ($search !== '') {
            $items->where('item_code', 'like', '%'.$search.'%');
        }
        foreach ($items->orderBy('barcodeable')->orderBy('item_code')->get(['id', 'item_code', 'barcodeable']) as $row) {
            if ((int) $row->barcodeable === 1) {
                $options[self::encode(self::KIND_ITEM, $row->id)] = '.'.$row->item_code.'.';
            } else {
                $options[self::encode(self::KIND_NONBARCODE, $row->id)] = '*'.$row->item_code.'*';
            }
        }

        return $options;
    }

    /**
     * Values the legacy ajaxedit callbacks wrote into the line when an option was picked.
     * Returns null when the id no longer exists.
     */
    public static function exchangeLineValues(string $kind, int $id, array $line): ?array
    {
        if ($kind === self::KIND_BARCODE) {
            $b = DB::table('tbl_item_barcode')->where('id', $id)->first();
            if (! $b) {
                return null;
            }

            return [
                'description' => $b->description,
                'purity' => (float) $b->purity,
                'quantity' => 1,
                'gweight' => (float) $b->gweight,
                'pweight' => (float) $b->pweight,
                'unitmaking' => (float) $b->unitmaking,
                'totalmaking' => ExchangeMath::totalMaking($b->unitmaking, $b->gweight),
                'item_id' => (int) $b->item_id,
                'item_details_id' => (int) $b->id,
                'barcodeable' => 1,
                'type' => ExchangeMath::TYPE_OUT,
                'pieces' => [],
            ];
        }

        $item = DB::table('tbl_item')->where('id', $id)->first();
        if (! $item) {
            return null;
        }

        $values = [
            'description' => $item->description,
            'purity' => (float) $item->actual_purity,
            'pweight' => ExchangeMath::pureWeight($line['gweight'] ?? 0, $item->actual_purity),
            'item_id' => (int) $item->id,
            'item_details_id' => 0,
        ];

        if ($kind === self::KIND_ITEM) {
            $values['barcodeable'] = 1;
            $values['type'] = ExchangeMath::TYPE_IN;
            $values['pieces'] = ExchangeMath::resizePieces($line['pieces'] ?? [], (int) ExchangeMath::num($line['quantity'] ?? 0), $line['gweight'] ?? null);
        } else {
            $values['barcodeable'] = 2;
            $values['pieces'] = [];
        }

        return $values;
    }

    /** The exchange line "Item" select. */
    public static function exchangeSelect(string $name = 'item'): Select
    {
        return Select::make($name)
            ->label('Item')
            ->placeholder('Select Item')
            ->required()
            ->searchable()
            ->native(false)
            ->live()
            ->options(function (Get $get, $livewire) {
                return self::exchangeSearch('', $get('../../branch'), self::editingExchangeId($livewire));
            })
            ->getSearchResultsUsing(function (string $search, Get $get, $livewire) {
                return self::exchangeSearch($search, $get('../../branch'), self::editingExchangeId($livewire));
            })
            ->getOptionLabelUsing(fn ($value) => self::label($value))
            ->afterStateUpdated(function ($state, Get $get, Set $set) {
                $parsed = self::parse($state);
                if (! $parsed) {
                    return;
                }
                [$kind, $id] = $parsed;

                // Legacy: "Item Already Selected" when the same barcode is used in another line.
                if ($kind === self::KIND_BARCODE) {
                    $count = 0;
                    foreach ((array) $get('../../lines') as $line) {
                        if ((string) ($line['item'] ?? '') === (string) $state) {
                            $count++;
                        }
                    }
                    if ($count > 1) {
                        $set('item', null);
                        Notification::make()->danger()->title('Please try again !')->body('Item Already Selected')->send();

                        return;
                    }
                }

                $values = self::exchangeLineValues($kind, $id, [
                    'gweight' => $get('gweight'),
                    'quantity' => $get('quantity'),
                    'pieces' => $get('pieces'),
                ]);
                if ($values === null) {
                    $set('item', null);

                    return;
                }
                foreach ($values as $key => $value) {
                    $set($key, $value);
                }
            });
    }

    /** The opening line "Item" select: every item (fetchselectoption tbl_item). */
    public static function openingSelect(string $name = 'item_id'): Select
    {
        return Select::make($name)
            ->label('Item')
            ->placeholder('Select Item')
            ->required()
            ->searchable()
            ->native(false)
            ->live()
            ->options(fn () => DB::table('tbl_item')->orderBy('item_code')->pluck('item_code', 'id')->all())
            ->afterStateUpdated(function ($state, Get $get, Set $set) {
                $item = DB::table('tbl_item')->where('id', (int) $state)->first();
                if (! $item) {
                    return;
                }
                $set('description', $item->description);
                $set('purity', (float) $item->actual_purity);
                $set('pweight', ExchangeMath::pureWeight($get('gweight'), $item->actual_purity));
                $set('barcodeable', (int) $item->barcodeable);
                $set('pieces', (int) $item->barcodeable === 1
                    ? ExchangeMath::resizePieces($get('pieces'), (int) ExchangeMath::num($get('quantity')), $get('gweight'))
                    : []);
            });
    }

    /** True for a line that took a barcode out (all inputs were read-only in the legacy page). */
    public static function isBarcodeOutLine(Get $get): bool
    {
        return (int) $get('barcodeable') === 1 && (int) $get('type') === ExchangeMath::TYPE_OUT;
    }

    /**
     * modals/modalentersubdetails.php as a nested repeater: one row per piece (row count follows the
     * line quantity), gross weight, tag weight (defaults to the gross weight), remarks and location.
     */
    public static function pieces(string $name = 'pieces'): Repeater
    {
        return Repeater::make($name)
            ->label('Pieces (one barcode per piece)')
            ->defaultItems(0)
            ->addable(false)
            ->deletable(false)
            ->reorderable(false)
            ->itemLabel(fn (array $state): string => 'Barcode: '.(($state['barcode'] ?? null) ?: 'NEW')
                .(! empty($state['readonly']) ? ' (sold, on layaway or on Shopify: not changed)' : ''))
            ->columns(['md' => 2, 'xl' => 4])
            ->schema([
                // an existing piece keeps its barcode row (id) and number; the save decides from the database,
                // not from these fields, which pieces are kept, re-used or new (ExchangeMath::applyOpeningLine())
                Hidden::make('id'),
                Hidden::make('barcode'),
                Hidden::make('readonly'),
                TextInput::make('gweight')
                    ->label('G.Weight (g)')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** ExchangeMath::weightAccuracy()))
                    ->required(fn (Get $get): bool => empty($get('readonly')))
                    ->disabled(fn (Get $get): bool => ! empty($get('readonly')))
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, Set $set) => $set('gweighttag', $state)),
                TextInput::make('gweighttag')
                    ->label('G.Weight Tag (g)')
                    ->numeric()
                    ->minValue(0)
                    ->disabled(fn (Get $get): bool => ! empty($get('readonly')))
                    ->step(1 / (10 ** ExchangeMath::weightAccuracy())),
                TextInput::make('remarks')
                    ->label('Remarks')
                    ->disabled(fn (Get $get): bool => ! empty($get('readonly')))
                    ->maxLength(200),
                Select::make('location')
                    ->label('Location')
                    ->placeholder('Select Location')
                    ->native(false)
                    ->searchable()
                    ->disabled(fn (Get $get): bool => ! empty($get('readonly')))
                    ->options(fn () => DB::table('tbl_location')->orderBy('code')->pluck('code', 'id')->all()),
            ]);
    }

    /** The modal's "sum of piece weights vs line gross weight" row. */
    public static function piecesTotal(string $piecesName = 'pieces'): TextEntry
    {
        return TextEntry::make('pieces_total')
            ->label('Pieces G.Weight / Line G.Weight')
            ->state(function (Get $get) use ($piecesName) {
                $sum = ExchangeMath::piecesGrossWeight($get($piecesName));
                $line = ExchangeMath::num($get('gweight'));

                return ExchangeMath::fmtWeight($sum).' / '.ExchangeMath::fmtWeight($line);
            })
            ->color(fn (Get $get) => abs(ExchangeMath::piecesGrossWeight($get($piecesName)) - ExchangeMath::num($get('gweight'))) < 0.0005 ? 'success' : 'danger');
    }

    protected static function editingExchangeId($livewire): ?int
    {
        if ($livewire instanceof EditRecord) {
            return (int) $livewire->getRecord()->getKey();
        }

        return null;
    }
}
