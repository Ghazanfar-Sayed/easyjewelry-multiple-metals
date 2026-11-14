<?php

namespace App\Filament\Resources\Openings\Schemas;

use App\Filament\Support\ExchangeMath;
use App\Models\Opening;
use App\Models\Party;
use App\Services\OpeningPieceEditor;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Edit Opening of a LOCKED opening for an administrator (OpeningPieceEditor): the date, "From" and
 * the lines are shown, not edited; under each line its pieces, where the ones still in stock can be
 * corrected (description, purity, gross / tag weight, making, remarks). A sold, layaway or Shopify
 * piece is shown disabled. Lines and totals are re-added from the pieces on save.
 */
class OpeningPiecesForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Open Metal')
                    ->description(OpeningPieceEditor::NOTE)
                    ->columns(['md' => 4])
                    ->components([
                        TextEntry::make('branch_name')->label('Branch')
                            ->state(fn (?Opening $record) => fetchbranchname($record?->branch)),
                        TextEntry::make('from_name')->label('From')
                            ->state(fn (?Opening $record) => Party::nameOf($record?->from_party ?? 0)),
                        TextEntry::make('opening_number')->label('Opening #')->weight('bold')
                            ->state(fn (?Opening $record) => $record?->getKey()),
                        TextEntry::make('date_shown')->label('Date')
                            ->state(fn (?Opening $record) => $record ? date('d/m/Y', strtotime((string) $record->date)) : null),
                    ]),

                Section::make('Items')
                    ->components([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable(false)
                            ->itemLabel(fn (array $state): string => trim(($state['item_code'] ?? '').' — '.($state['summary'] ?? ''), ' —'))
                            ->schema([
                                Hidden::make('id'),
                                self::pieces()->visible(fn (Get $get): bool => (int) $get('barcodeable') === 1),
                                TextEntry::make('no_pieces')->hiddenLabel()
                                    ->state('Not a barcoded item: this line stays as it is.')
                                    ->visible(fn (Get $get): bool => (int) $get('barcodeable') !== 1),
                            ]),
                    ]),

                Section::make('Totals (after saving)')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->components([
                        TextEntry::make('total_quantity')->label('Total Quantity')->weight('bold')
                            ->state(fn (Get $get) => (int) self::totals($get('lines'))['quantity'].' Pcs'),
                        TextEntry::make('total_gweight')->label('Total Gross Weight')->weight('bold')
                            ->state(fn (Get $get) => ExchangeMath::fmtWeight(self::totals($get('lines'))['gweight'])),
                        TextEntry::make('total_pweight')->label('Total Pure Weight')->weight('bold')
                            ->state(fn (Get $get) => ExchangeMath::fmtWeight(self::totals($get('lines'))['pweight'])),
                        TextEntry::make('total_making')->label('Total Making')->weight('bold')
                            ->state(fn (Get $get) => ExchangeMath::fmtAmount(self::totals($get('lines'))['making'])),
                    ]),
            ]);
    }

    /** The pieces of one line; a piece that is not in stock is disabled (and so not sent). */
    protected static function pieces(): Repeater
    {
        $weightStep = 1 / (10 ** ExchangeMath::weightAccuracy());
        $amountStep = 1 / (10 ** ExchangeMath::amountAccuracy());
        $readOnly = fn (Get $get): bool => ! $get('editable');

        return Repeater::make('pieces')
            ->label('Pieces')
            ->addable(false)
            ->deletable(false)
            ->reorderable(false)
            ->itemLabel(fn (array $state): string => 'Barcode: '.($state['barcode'] ?? '').(! empty($state['editable']) ? '' : ' — '.($state['status'] ?? '').' (read-only)'))
            ->columns(['md' => 4, 'xl' => 8])
            ->schema([
                Hidden::make('id'),
                Hidden::make('editable'),
                TextInput::make('description')->label('Description')->maxLength(500)->required()
                    ->disabled($readOnly)->columnSpan(['md' => 2, 'xl' => 2]),
                TextInput::make('purity')->label('Purity')->numeric()->minValue(0)->maxValue(1)->step('any')->required()
                    ->disabled($readOnly)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('pweight', ExchangeMath::pureWeight($get('gweight'), $state))),
                TextInput::make('gweight')->label('G.Weight (g)')->numeric()->minValue(0)->step($weightStep)->required()
                    ->disabled($readOnly)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        $set('pweight', ExchangeMath::pureWeight($state, $get('purity')));
                        $set('totalmaking', ExchangeMath::totalMaking($get('unitmaking'), $state));
                        $set('gweighttag', $state);
                    }),
                TextInput::make('gweighttag')->label('Tag (g)')->numeric()->minValue(0)->step($weightStep)
                    ->disabled($readOnly),
                TextInput::make('pweight')->label('P.Weight (g)')->numeric()->readOnly()->dehydrated(false),
                TextInput::make('unitmaking')->label('Unit Making')->numeric()->minValue(0)->step($amountStep)
                    ->disabled($readOnly)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('totalmaking', ExchangeMath::totalMaking($state, $get('gweight')))),
                TextInput::make('totalmaking')->label('Total Making')->numeric()->minValue(0)->step($amountStep)
                    ->disabled($readOnly)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('unitmaking', ExchangeMath::unitMaking($state, $get('gweight')))),
                TextInput::make('remarks')->label('Remarks')->maxLength(200)
                    ->disabled($readOnly)->columnSpan(['md' => 2, 'xl' => 2]),
            ]);
    }

    /** The form state of a locked opening (OpeningPieceEditor::lines()). */
    public static function fill(int $openingId): array
    {
        $w = ExchangeMath::weightAccuracy();
        $a = ExchangeMath::amountAccuracy();

        return array_map(fn (array $line) => [
            'id' => $line['id'],
            'item_code' => $line['item_code'],
            'barcodeable' => $line['barcodeable'],
            'summary' => (string) $line['row']->description.' | '.(int) $line['row']->quantity.' Pcs | '.ExchangeMath::fmtWeight($line['row']->gweight),
            // stored line figures, for the totals of a line without pieces
            'quantity' => (float) $line['row']->quantity,
            'gweight' => (float) $line['row']->gweight,
            'pweight' => (float) $line['row']->pweight,
            'totalmaking' => (float) $line['row']->totalmaking,
            'pieces' => array_map(fn (array $p) => [
                'id' => $p['id'],
                'editable' => $p['editable'],
                'barcode' => $p['barcode'],
                'status' => $p['status'],
                'description' => $p['description'],
                'purity' => $p['purity'],
                'gweight' => round($p['gweight'], $w),
                'gweighttag' => round($p['gweighttag'], $w),
                'pweight' => round($p['pweight'], $w),
                'unitmaking' => round($p['unitmaking'], $a),
                'totalmaking' => $p['totalmaking'],
                'remarks' => $p['remarks'],
            ], $line['pieces']),
        ], OpeningPieceEditor::lines($openingId));
    }

    /** What the totals will be: a line with pieces is the sum of its pieces, any other line as stored. */
    public static function totals(?array $lines): array
    {
        $t = ['quantity' => 0.0, 'gweight' => 0.0, 'pweight' => 0.0, 'making' => 0.0];

        foreach ((array) $lines as $line) {
            $pieces = (array) ($line['pieces'] ?? []);
            if ($pieces === []) {
                $t['quantity'] += ExchangeMath::num($line['quantity'] ?? 0);
                $t['gweight'] += ExchangeMath::num($line['gweight'] ?? 0);
                $t['pweight'] += ExchangeMath::num($line['pweight'] ?? 0);
                $t['making'] += ExchangeMath::num($line['totalmaking'] ?? 0);

                continue;
            }
            foreach ($pieces as $piece) {
                $t['quantity']++;
                $t['gweight'] += ExchangeMath::num($piece['gweight'] ?? 0);
                $t['pweight'] += ExchangeMath::pureWeight($piece['gweight'] ?? 0, $piece['purity'] ?? 0);
                $t['making'] += ExchangeMath::totalMaking($piece['unitmaking'] ?? 0, $piece['gweight'] ?? 0);
            }
        }

        return $t;
    }

    /** The posted pieces, barcode id => values (disabled pieces arrive without values and change nothing). */
    public static function postedPieces(array $data): array
    {
        $pieces = [];
        foreach ((array) ($data['lines'] ?? []) as $line) {
            foreach ((array) ($line['pieces'] ?? []) as $piece) {
                if ((int) ($piece['id'] ?? 0) > 0) {
                    $pieces[(int) $piece['id']] = $piece;
                }
            }
        }

        return $pieces;
    }
}
