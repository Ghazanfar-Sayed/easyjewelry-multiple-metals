<?php

namespace App\Filament\Support;

use App\Support\PurityDifference;
use App\Support\Stones;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/**
 * The "Item Details" pop-up of a bill / invoice line in the panel, laid out like WinGold's (user, 2026-12-19):
 * the line's item, description, purity and net weight on top, then boxes of four columns that line up and have no
 * gaps (user, 2026-12-26), each row of the first one reading weight × rate = amount —
 *
 *   Weight / Quantity   | Rate              | Amount           | Tax
 *   Gross Weight        | Making Rate       | Making Value     | Tax @ vat% (on the making)
 *   Stone Weight        | Stone Rate        | Stone Value      | Tax on stones (always 0, App\Support\Stones)
 *   Pure Weight         | Metal Rate        | Metal Value      | Tax on the metal (a Fix W/O Hedge line's)
 *
 *   Totals
 *   No of Pieces        | Total Amount      | Total Tax        | Net Amount
 *
 * On a bill ($standardPurity given) the top row reads Standard Purity | Actual Purity | Difference, the pure weight is
 * the Actual Pure Wt., and between the two boxes comes App\Support\PurityDifference:
 *
 *   Purity
 *   Net Weight          | Standard Pure Wt. | Purity Diff.     | Purity Diff. Value (a Fix bill)
 *
 * What a figure means is said in the tooltip of its label, so that every row is one line high.
 *
 * and a status line (line no | item | description | purity | gross | net amount). Every input is live and runs
 * through the SAME line maths as the line itself (the form passes its own BillMath / InvoiceMath call), so the
 * pop-up shows the figures the line will get. Save writes the fields back into that repeater item and runs the
 * form's own line recompute; Close / Esc / the backdrop leave the line as it was. ‹ Previous / Next › save the line
 * and open the neighbour line.
 *
 * Opened by the line's "Item Details" button, or by the form itself when an item is chosen on a line (open()).
 */
final class ItemDetailsAction
{
    public const NAME = 'itemDetails';

    /** The line fields the pop-up shows; editable ones as the form says, the computed ones always read-only. */
    public const LINE_FIELDS = ['description', 'purity', 'quantity', 'gweight', 'stone_weight', 'stone_rate', 'stone_value', 'pweight', 'unitmaking', 'totalmaking', 'subtotal', 'vat', 'total'];

    /** The line fields the maths work out, set back on the pop-up after every change and written back on Save. */
    public const COMPUTED_FIELDS = ['pweight', 'stone_value', 'unitmaking', 'totalmaking', 'subtotal', 'vat', 'total'];

    /** The line fields shown with the weight's decimals; the pieces have none, the others the amount's. */
    private const WEIGHT_FIELDS = ['purity', 'gweight', 'stone_weight', 'pweight'];

    /**
     * The row button and its pop-up.
     *
     * @param  Closure(Get $get): array<string, mixed>  $header  the line maths' header, from the form (the repeater's Get)
     * @param  Closure(array<string, mixed> $line, array<string, mixed> $header, ?string $trigger, string $operation): array<string, mixed>  $compute  the line's own maths, $trigger = the field just typed
     * @param  Closure(array<string, mixed> $line, array<string, mixed> $header, string $operation): array<string, mixed>  $save  the form's recompute of the line written back (pieces and all)
     * @param  Closure(array<string, mixed> $line, string $operation): list<string>  $editable  the line fields the user may type on this line
     * @param  Closure(array<string, mixed> $line, array<string, mixed> $header): float  $vatRate  the line's VAT percentage
     * @param  Closure(Get $get): string  $currency  the document's currency code
     * @param  bool  $makingInBaseCurrency  the making is typed in the base currency (wholesale pages): its document value is ÷ the exchange rate
     * @param  list<string>  $hidden  line fields this page has no input for (e.g. the wholesale invoice's quantity)
     * @param  (Closure(array<string, mixed> $line): float)|null  $standardPurity  bills: the line's standard purity (App\Support\PurityDifference)
     */
    public static function make(
        Closure $header,
        Closure $compute,
        Closure $save,
        Closure $editable,
        Closure $vatRate,
        Closure $currency,
        bool $makingInBaseCurrency = false,
        array $hidden = [],
        ?Closure $standardPurity = null,
    ): Action {
        $context = function (array $arguments, Repeater $component, Get $get) use ($header, $editable, $currency): ?array {
            $items = array_filter((array) $component->getRawState(), 'is_array');
            $key = (string) ($arguments['item'] ?? '');
            if (! array_key_exists($key, $items)) {
                return null;
            }
            $operation = $component->getContainer()->getOperation();
            $keys = array_map('strval', array_keys($items));
            $position = (int) array_search($key, $keys, true);

            return [
                'key' => $key,
                'line' => $items[$key],
                'header' => $header($get),
                'operation' => $operation,
                'editable' => $editable($items[$key], $operation),
                'currency' => $currency($get),
                'number' => $position + 1,
                'previous' => $keys[$position - 1] ?? null,
                'next' => $keys[$position + 1] ?? null,
            ];
        };

        return Action::make(self::NAME)
            ->label('Item Details')
            ->tooltip('Item Details: weights, stones, making and tax of this line')
            ->icon(Heroicon::OutlinedSparkles)
            ->iconButton()
            ->color('gray')
            ->modalHeading('Item Details')
            ->modalWidth(Width::SevenExtraLarge)
            ->modalSubmitActionLabel('Save')
            ->modalCancelActionLabel('Close')
            ->extraModalFooterActions(function (Action $action, array $arguments, Repeater $component, Get $get) use ($context): array {
                $line = $context($arguments, $component, $get);

                return [
                    $action->makeModalSubmitAction('previousItem', ['go' => 'previous'])
                        ->label('‹ Previous')
                        ->tooltip('Save this line and open the line before it')
                        ->disabled(($line['previous'] ?? null) === null),
                    $action->makeModalSubmitAction('nextItem', ['go' => 'next'])
                        ->label('Next ›')
                        ->tooltip('Save this line and open the line after it')
                        ->disabled(($line['next'] ?? null) === null),
                ];
            })
            ->fillForm(function (array $arguments, Repeater $component, Get $get) use ($context, $vatRate, $makingInBaseCurrency, $standardPurity): array {
                $line = $context($arguments, $component, $get);
                if ($line === null) {
                    return [];
                }
                $state = array_intersect_key($line['line'], array_flip(self::LINE_FIELDS));

                return ['item' => self::itemLabel($line['line'])] + $state
                    + self::derived($line['line'], $line['header'], $vatRate($line['line'], $line['header']), $makingInBaseCurrency)
                    + self::purityFigures($line['line'], $line['header'], $standardPurity);
            })
            ->schema(function (array $arguments, Repeater $component, Get $get) use ($context, $compute, $vatRate, $makingInBaseCurrency, $hidden, $standardPurity): array {
                $line = $context($arguments, $component, $get);
                if ($line === null) {
                    return [];
                }

                return self::components($line, $compute, $vatRate, $makingInBaseCurrency, $hidden, $standardPurity);
            })
            ->action(function (array $arguments, array $data, Repeater $component, Get $get, Set $set, mixed $livewire) use ($context, $save): void {
                $line = $context($arguments, $component, $get);
                if ($line === null) {
                    return;
                }

                $written = $line['line'];
                foreach (array_unique([...$line['editable'], ...self::COMPUTED_FIELDS]) as $field) {
                    if (array_key_exists($field, $data)) {
                        $written[$field] = $data[$field];
                    }
                }

                $items = (array) $component->getRawState();
                $items[$line['key']] = $save($written, $line['header'], $line['operation']);
                $set($component->getName(), $items);

                // ‹ Previous / Next ›: the neighbour line's pop-up in place of this one (a context of its own, so the
                // page does not take the new pop-up for this one and close it)
                $neighbour = match ($arguments['go'] ?? null) {
                    'previous' => $line['previous'],
                    'next' => $line['next'],
                    default => null,
                };
                if ($neighbour !== null && is_object($livewire) && method_exists($livewire, 'replaceMountedAction')) {
                    $livewire->replaceMountedAction(self::NAME, ['item' => $neighbour], ['schemaComponent' => $component->getKey(), 'item' => $neighbour]);
                }
            });
    }

    /**
     * Open the pop-up of the line a field belongs to (called from the item select's afterStateUpdated, like WinGold
     * opens Item Details as soon as an item is entered).
     */
    public static function open(Component $field, mixed $livewire): void
    {
        if (! is_object($livewire) || ! method_exists($livewire, 'mountAction')) {
            return;
        }

        $item = $field->getContainer();
        while ($item !== null && ! ($item->getParentComponent() instanceof Repeater)) {
            $item = $item->getParentComponent()?->getContainer();
        }
        $repeater = $item?->getParentComponent();
        if (! $repeater instanceof Repeater) {
            return;
        }

        $livewire->mountAction(self::NAME, ['item' => (string) $item->getStatePath(isAbsolute: false)], ['schemaComponent' => $repeater->getKey()]);
    }

    /**
     * The pop-up's own read-only figures of a line: net weight, the VAT split (making / stones / metal) and the metal's
     * value and rate per pure gram.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $header
     * @return array{net_weight: string, making_vat: string, stone_vat: string, metal_rate: string, metal_value: string, metal_vat: string}
     */
    public static function derived(array $line, array $header, float $vatRate, bool $makingInBaseCurrency): array
    {
        $exchangerate = InvoiceMath::num($header['exchangerate'] ?? 1);
        $exchangerate = $exchangerate > 0 ? $exchangerate : 1.0;
        $making = InvoiceMath::num($line['totalmaking'] ?? 0);
        // the making in the document's currency, like the subtotal it is part of
        $makingInDocument = $makingInBaseCurrency ? $making / $exchangerate : $making;
        $metalValue = InvoiceMath::num($line['subtotal'] ?? 0) - $makingInDocument - InvoiceMath::num($line['stone_value'] ?? 0);
        $pure = InvoiceMath::num($line['pweight'] ?? 0);
        $makingVat = InvoiceMath::amount($makingInDocument * $vatRate / 100);

        return [
            'net_weight' => InvoiceMath::fmtWeight(Stones::netWeight($line['gweight'] ?? 0, $line['stone_weight'] ?? 0)),
            'making_vat' => InvoiceMath::fmtAmount($makingVat),
            'stone_vat' => InvoiceMath::fmtAmount(0),
            'metal_rate' => number_format($pure > 0 ? $metalValue / $pure : 0.0, 4, '.', ''),
            'metal_value' => InvoiceMath::fmtAmount($metalValue),
            'metal_vat' => InvoiceMath::fmtAmount(InvoiceMath::num($line['vat'] ?? 0) - $makingVat),
        ];
    }

    /**
     * A bill line's purities and what is between them (App\Support\PurityDifference), nothing where the page has none.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $header  'fix' = a Fix bill: the difference has a price
     * @return array<string, string>
     */
    public static function purityFigures(array $line, array $header, ?Closure $standardPurity): array
    {
        if ($standardPurity === null) {
            return [];
        }

        $figures = PurityDifference::line($line, $standardPurity($line), (bool) ($header['fix'] ?? false));
        $standard = PurityDifference::stockPurity($figures + $line);
        $purity = InvoiceMath::num($line['purity'] ?? 0);

        return [
            'standard_purity' => PurityDifference::format($standard),
            'purity_difference' => PurityDifference::format($purity - $standard),
            'standard_pweight' => InvoiceMath::fmtWeight(PurityDifference::stockWeight($figures + $line)),
            'purity_diff' => InvoiceMath::fmtWeight($figures['purity_diff']),
            'purity_diff_value' => InvoiceMath::fmtAmount($figures['purity_diff_value']),
        ];
    }

    /**
     * The pop-up's fields.
     *
     * @param  array{key: string, line: array<string, mixed>, header: array<string, mixed>, operation: string, editable: list<string>, currency: string, number: int, previous: ?string, next: ?string}  $context
     * @param  list<string>  $hidden
     * @return list<Component>
     */
    private static function components(array $context, Closure $compute, Closure $vatRate, bool $makingInBaseCurrency, array $hidden, ?Closure $standardPurity = null): array
    {
        $base = (string) (fetchcurrencyabb(1) ?: 'AED');
        $currency = $context['currency'] !== '' ? $context['currency'] : $base;
        $makingCurrency = $makingInBaseCurrency ? $base : $currency;
        $rate = $vatRate($context['line'], $context['header']);
        $editable = $context['editable'];

        // every typed field runs the line's maths again: the computed fields and the pop-up's own figures follow
        $react = fn (string $trigger): Closure => function (Get $get, Set $set) use ($context, $compute, $vatRate, $makingInBaseCurrency, $hidden, $standardPurity, $trigger): void {
            $line = $context['line'];
            foreach (self::LINE_FIELDS as $field) {
                if (! in_array($field, $hidden, true)) {
                    $line[$field] = $get($field);
                }
            }
            $line = $compute($line, $context['header'], $trigger, $context['operation']);
            // the field just typed too: it gets its decimals (PaddedNumberCast)
            foreach (array_intersect_key($line, array_flip(self::COMPUTED_FIELDS)) + [$trigger => $get($trigger)] as $field => $value) {
                $set($field, $value);
            }
            $derived = self::derived($line, $context['header'], $vatRate($line, $context['header']), $makingInBaseCurrency)
                + self::purityFigures($line, $context['header'], $standardPurity);
            foreach ($derived as $field => $value) {
                $set($field, $value);
            }
        };

        $input = function (string $name, string $label, ?string $suffix = null) use ($editable, $react): TextInput {
            $decimals = match (true) {
                $name === 'quantity' => 0,
                in_array($name, self::WEIGHT_FIELDS, true) => InvoiceMath::weightAccuracy(),
                default => InvoiceMath::amountAccuracy(),
            };
            $field = TextInput::make($name)->label($label)->suffix($suffix)->stateCast(new PaddedNumberCast($decimals));
            if (! in_array($name, $editable, true)) {
                return $field->readOnly();
            }

            return $field->type('number')->step('any')->inputMode('decimal')->rule('numeric')
                ->live(onBlur: true)->afterStateUpdated($react($name));
        };

        // the four columns, rows lined up on a wide screen; on a narrow one each column stays together
        $cell = fn (Component $component, int $row, int $column): Component => $component
            ->columnStart(['lg' => $column])
            ->columnOrder(['default' => $column * 100 + $row, 'lg' => $row * 10 + $column]);
        $heading = fn (string $title, int $column): Component => $cell(Text::make($title)->weight(FontWeight::SemiBold), 0, $column);

        $gross = $input('gweight', 'Gross Weight', 'g')
            ->required()
            ->autofocus(in_array('gweight', $editable, true));
        $stone = $input('stone_weight', 'Stone Weight', 'g')
            ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get) {
                if (InvoiceMath::num($value) > InvoiceMath::num($get('gweight'))) {
                    $fail('The stone weight cannot be more than the gross weight.');
                }
            });
        // a retail invoice's barcode (its weights are the piece's): the amount is what the user types first
        $total = $input('total', 'Net Amount', $currency)
            ->autofocus(! in_array('gweight', $editable, true) && in_array('total', $editable, true))
            ->extraInputAttributes(['class' => 'font-semibold']);

        // a bill has a box more: the standard pure weight and what is between it and the actual one
        $purities = $standardPurity !== null;
        $fix = (bool) ($context['header']['fix'] ?? false);
        $about = fn (TextInput $field, string $meaning): TextInput => $field->hintIcon(Heroicon::OutlinedInformationCircle, $meaning);
        $net = $about(TextInput::make('net_weight')->label('Net Weight')->suffix('g')->readOnly(), 'Gross weight − stone weight');

        $columns = [
            $heading('Weight / Quantity', 1),
            $heading('Rate', 2),
            $heading('Amount', 3),
            $heading('Tax', 4),

            $cell($gross, 1, 1),
            $cell($about($input('unitmaking', 'Making Rate', $makingCurrency.'/g'), 'Per gram of the gross weight, stones included'), 1, 2),
            $cell($input('totalmaking', 'Making Value', $makingCurrency), 1, 3),
            $cell(TextInput::make('making_vat')->label('Tax @ '.self::percent($rate).' %')->suffix($currency)->readOnly(), 1, 4),

            $cell($stone, 2, 1),
            $cell($input('stone_rate', 'Stone Rate', $base.'/g'), 2, 2),
            $cell($input('stone_value', 'Stone Value', $currency), 2, 3),
            $cell($about(TextInput::make('stone_vat')->label('Tax on stones')->suffix($currency)->readOnly(), 'No VAT on stones'), 2, 4),

            $cell($about($input('pweight', $purities ? 'Actual Pure Wt.' : 'Pure Weight', 'g'), $purities ? 'Net weight × actual purity: what the supplier is owed' : 'Net weight × purity'), 3, 1),
            $cell($about(TextInput::make('metal_rate')->label('Metal Rate')->suffix($currency.'/g')->readOnly(), 'Metal value ÷ pure weight'), 3, 2),
            $cell(TextInput::make('metal_value')->label('Metal Value')->suffix($currency)->readOnly(), 3, 3),
            $cell(TextInput::make('metal_vat')->label('Tax on the metal')->suffix($currency)->readOnly(), 3, 4),
        ];

        $purity = array_values(array_filter([
            $net,
            $about(TextInput::make('standard_pweight')->label('Standard Pure Wt.')->suffix('g')->readOnly(), 'Net weight × standard purity: what the stock gets'),
            $about(TextInput::make('purity_diff')->label('Purity Diff.')->suffix('g')->readOnly(), 'Actual − standard pure weight: + a loss, − a gain'),
            $fix ? $about(TextInput::make('purity_diff_value')->label('Purity Diff. Value')->suffix($currency)->readOnly(), 'Its part of the metal value') : null,
        ]));

        // the wholesale invoice has no pieces: the amounts keep their columns
        $pieces = ! in_array('quantity', $hidden, true);
        $totals = array_values(array_filter([
            $pieces ? $input('quantity', 'No of Pieces') : null,
            $input('subtotal', 'Total Amount', $currency)->extraInputAttributes(['class' => 'font-semibold'])->columnStart(['lg' => 2]),
            $input('vat', 'Total Tax', $currency),
            $total,
        ]));
        $box = ['default' => 1, 'sm' => 2, 'lg' => 4];

        $status = function (Get $get) use ($context, $currency): string {
            return implode('  |  ', [
                $context['number'],
                self::itemCode($context['line']),
                (string) $get('description'),
                InvoiceMath::fmtWeight($get('purity')),
                InvoiceMath::fmtWeight($get('gweight')).' g',
                number_format(InvoiceMath::num($get('total')), InvoiceMath::amountAccuracy()).' '.$currency,
            ]);
        };

        return [
            Grid::make(['default' => 1, 'md' => $purities ? 6 : 5])->components(array_values(array_filter([
                TextInput::make('item')->label('Item')->readOnly()->dehydrated(false),
                TextInput::make('description')->label('Description')->required()->maxLength(1000)->columnSpan(['md' => 2])
                    ->readOnly(! in_array('description', $editable, true)),
                $purities ? TextInput::make('standard_purity')->label('Standard Purity')->readOnly() : null,
                $input('purity', $purities ? 'Actual Purity' : 'Purity'),
                $purities ? TextInput::make('purity_difference')->label('Difference')->readOnly() : $net,
            ]))),
            Fieldset::make('Weights and amounts')->columns(['default' => 1, 'lg' => 4])->components($columns),
            ...($purities ? [Fieldset::make('Purity')->columns($box)->components($purity)] : []),
            Fieldset::make('Totals')->columns($box)->components($totals),
            Text::make($status)->weight(FontWeight::SemiBold),
        ];
    }

    /**
     * "CODE - description" of the line's item (the barcode for a picked barcode).
     *
     * @param  array<string, mixed>  $line
     */
    private static function itemLabel(array $line): string
    {
        $code = self::itemCode($line);
        $barcode = filled($line['pid'] ?? null) && ItemPicker::kind($line['pid']) !== ItemPicker::NONBARCODE ? ItemPicker::label($line['pid']) : null;

        return trim($code.($barcode ? ' · '.$barcode : ''));
    }

    /** @param  array<string, mixed>  $line */
    private static function itemCode(array $line): string
    {
        return (string) (fetchitemcode($line['item_id'] ?? null) ?: '—');
    }

    private static function percent(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.') ?: '0';
    }
}
