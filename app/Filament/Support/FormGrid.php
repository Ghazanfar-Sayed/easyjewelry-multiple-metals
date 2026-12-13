<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Field;
use Filament\Infolists\Components\Entry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;

/**
 * PORT-ERA ADDITION: the grid of a simple create / edit form. The panel content is full width
 * (AdminPanelProvider maxContentWidth(Width::Full)), so two columns stretched every input to half
 * the screen on a laptop or a large monitor. This grid puts the inputs one after another along the
 * row instead, by the width the form really has (a container query, so the same form in a pop-up
 * keeps two columns): one column when narrow, two from 672px, three from 1024px (a laptop) and four
 * from 1280px (a large screen). A form is then a few short rows rather than long stretched ones.
 */
class FormGrid
{
    /** @var array<string, int> the columns per width of the form (container breakpoints) */
    public const COLUMNS = ['default' => 1, '@2xl' => 2, '@5xl' => 3, '@7xl' => 4];

    /** @var array<string, int|string> a longer input (name, address, description): the whole row while narrow, two columns from a laptop */
    public const WIDE = ['default' => 'full', '@5xl' => 2];

    /**
     * The form's inputs in the responsive grid.
     *
     * @param  array<Component|Field|Entry>  $components
     */
    public static function make(array $components): Grid
    {
        // the whole row of the form's own grid (a resource form is two columns by default)
        return Grid::make(self::COLUMNS)->gridContainer()->columnSpanFull()->schema($components);
    }
}
