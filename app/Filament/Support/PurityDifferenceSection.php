<?php

namespace App\Filament\Support;

use App\Services\PurityDifferenceReport;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Alignment;
use Illuminate\Database\Eloquent\Model;

/**
 * The "Purity Difference" section of the View Bill and View Purchase Return pages: the lines whose purity is not
 * the item's standard one (App\Support\PurityDifference); hidden on a document without one. The Classic pages show
 * the same with resources/views/partials/purity-difference-document.blade.php.
 */
final class PurityDifferenceSection
{
    /** @param  string  $doc  bill / purchase_return */
    public static function make(string $doc): Section
    {
        $columns = [TableColumn::make('Item')];
        $entries = [TextEntry::make('item_code')->hiddenLabel()];
        foreach (PurityDifferenceReport::FIGURES as $figure => $label) {
            $columns[] = TableColumn::make($label)->alignment(Alignment::End);
            $entries[] = TextEntry::make($figure)->hiddenLabel()->alignEnd();
        }

        return Section::make($doc === 'purchase_return' ? 'Purity Difference taken back' : 'Purity Difference')
            ->description(PurityDifferenceReport::documentNote($doc))
            ->visible(fn (Model $record): bool => self::rows($doc, $record) !== [])
            ->components([
                RepeatableEntry::make('purity_differences')
                    ->hiddenLabel()
                    ->state(fn (Model $record): array => self::rows($doc, $record))
                    ->table($columns)
                    ->schema($entries),
            ]);
    }

    /** @return list<array<string, string>> */
    private static function rows(string $doc, Model $record): array
    {
        $currency = fetchcurrencyabb($record->currency);

        return array_map(function (array $line) use ($currency): array {
            $row = ['item_code' => $line['item_code']];
            foreach (array_keys(PurityDifferenceReport::FIGURES) as $figure) {
                $row[$figure] = PurityDifferenceReport::format($figure, $line[$figure]);
            }
            $row['amount'] = $row['amount'] === '' ? '-' : $row['amount'].' '.$currency;

            return $row;
        }, app(PurityDifferenceReport::class)->document($doc, (int) $record->getKey()));
    }
}
