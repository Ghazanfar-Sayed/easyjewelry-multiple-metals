<?php

namespace App\Filament\Pages\Reports\Concerns;

use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * The live filter bar of ReportPage (a Filament form in a section above the report) for the pages whose
 * filters are their own #[Url] properties (?fromdate=...&todate=...) rather than ReportPage's `filters`
 * array: the form has no state path, so each field is bound to the page property of the same name and
 * the links the classic pages and tests already use keep working.
 *
 * @property-read Schema $filtersForm
 */
trait HasPropertyFilters
{
    /** @return array<Component> */
    abstract protected function filterComponents(): array;

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema($this->filterComponents()),
            ])
            ->live();
    }
}
