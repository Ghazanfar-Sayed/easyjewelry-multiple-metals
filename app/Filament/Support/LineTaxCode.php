<?php

namespace App\Filament\Support;

use App\Support\TaxCodeOverride;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;

/**
 * FTA plan R1.1 in the panel: the per-line tax code override of the invoice, bill, sales return and
 * purchase return forms (App\Support\TaxCodeOverride).
 *
 * Every line row carries two hidden fields (tax_code, tax_code_reason: blank = the rules decide); the
 * "Tax code" button of a row (only for a role with the permission) opens a small form to pick an
 * active code and give the reason, then the line's VAT is worked out again in the form. The server
 * works it out once more when the document is saved (the Math classes read tax_code) and refuses an
 * override it does not accept (TaxCodeOverride::error()).
 */
class LineTaxCode
{
    /** The two hidden fields every line row carries. */
    public static function fields(): array
    {
        return [
            Hidden::make('tax_code')->dehydrated(),
            Hidden::make('tax_code_reason')->dehydrated(),
        ];
    }

    /**
     * The row button.
     *
     * @param  string  $kind  invoice / salesreturn / bill / purchasereturn
     * @param  Closure(array $items, Get $get, Repeater $component): array  $recompute  the form's own recompute of every line
     */
    public static function action(string $kind, Closure $recompute): Action
    {
        $code = fn (array $arguments, Repeater $component): ?string => TaxCodeOverride::clean($component->getRawItemState($arguments['item'])['tax_code'] ?? null);

        return Action::make('taxCode')
            ->label(fn (array $arguments, Repeater $component) => ($c = $code($arguments, $component)) ? 'Tax code: '.$c : 'Tax code')
            ->tooltip(fn (array $arguments, Repeater $component) => ($c = $code($arguments, $component))
                ? 'Tax code '.$c.' chosen: '.($component->getRawItemState($arguments['item'])['tax_code_reason'] ?? '')
                : 'Tax code: the rules decide (click to choose another code)')
            ->icon(Heroicon::OutlinedReceiptPercent)
            ->iconButton()
            ->color(fn (array $arguments, Repeater $component) => $code($arguments, $component) ? 'warning' : 'gray')
            ->visible(fn () => TaxCodeOverride::allowed())
            ->modalHeading('Tax code of this line')
            ->modalDescription('The rules choose the code of every line (Settings > General "VAT rules", the item, the party). Choose another code only when the rules are wrong for this line, and say why: the change is kept in the audit log. The VAT of the line follows the code: the VAT rate for SR, none for any other code.')
            ->modalSubmitActionLabel('Apply')
            ->fillForm(fn (array $arguments, Repeater $component): array => [
                'tax_code' => $code($arguments, $component),
                'tax_code_reason' => $component->getRawItemState($arguments['item'])['tax_code_reason'] ?? null,
            ])
            ->schema([
                Select::make('tax_code')
                    ->label('Tax code')
                    ->options(fn () => TaxCodeOverride::codes($kind))
                    ->placeholder('The rules decide')
                    ->live(),
                Textarea::make('tax_code_reason')
                    ->label('Reason')
                    ->rows(2)
                    ->minLength(3)
                    ->maxLength(TaxCodeOverride::REASON_MAX)
                    ->required(fn (Get $get) => filled($get('tax_code')))
                    ->visible(fn (Get $get) => filled($get('tax_code'))),
            ])
            ->action(function (array $arguments, array $data, Repeater $component, Get $get, Set $set) use ($recompute): void {
                $items = (array) $component->getRawState();
                $key = $arguments['item'];
                if (! isset($items[$key])) {
                    return;
                }

                $chosen = TaxCodeOverride::clean($data['tax_code'] ?? null);
                $items[$key]['tax_code'] = $chosen;
                $items[$key]['tax_code_reason'] = $chosen ? trim((string) ($data['tax_code_reason'] ?? '')) : null;

                $set($component->getName(), $recompute($items, $get, $component));
            });
    }
}
