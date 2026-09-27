<?php

namespace App\Filament\Resources\MetalStocktakings\Pages;

use App\Filament\Resources\MetalStocktakings\MetalStocktakingResource;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Support\ExchangeMath;
use App\Models\MetalStocktaking;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Read-only "View Stocktaking" (legacy viewstocktaking.php, ViewstocktakingController).
 *
 * The legacy card showed the stocktaking number, date, the branch name, then the two barcode lists
 * built from the stored comma separated id strings (availableitems / missingitems): barcode,
 * description, gross weight in green / red and the location code when the barcode has one.
 * The totals underneath are the legacy JavaScript sums of those lists
 * (ExchangeMath::stocktakingTotals), which is what the stored total* columns hold.
 */
class ViewMetalStocktaking extends ViewRecord
{
    protected static string $resource = MetalStocktakingResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewstocktaking', 'viewstocktakings']);
    }

    /** validatepermission($sessionbranch, $branch) of the legacy page. */
    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        abort_unless(static::canAccess(), 403);

        validatepermission(Legacy::sessionBranch(), $this->getRecord()->branch);
    }

    public function getTitle(): string|Htmlable
    {
        return 'View Stocktaking #'.$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return DocumentViewActions::branchName($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->color('warning'),
        ];
    }

    /** @return array<int, int> */
    public function availableIds(): array
    {
        return ExchangeMath::idsFromList($this->getRecord()->availableitems);
    }

    /** @return array<int, int> */
    public function missingIds(): array
    {
        return ExchangeMath::idsFromList($this->getRecord()->missingitems);
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Stocktaking')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->components([
                        TextEntry::make('id')->label('Stocktaking #')->weight('bold'),

                        TextEntry::make('date')->label('Date')
                            ->state(fn (MetalStocktaking $record) => DocumentViewActions::date($record->date)),

                        TextEntry::make('branch')->label('Branch')->weight('bold')
                            ->state(fn (MetalStocktaking $record) => fetchbranchname($record->branch)),
                    ]),

                Section::make('Barcodes')
                    ->columns(['md' => 2])
                    ->components([
                        TextEntry::make('available_list')
                            ->label(fn () => 'Available ('.count($this->availableIds()).')')
                            ->color('success')
                            ->html()
                            ->state(fn () => ExchangeMath::stocktakingListHtml($this->availableIds(), 'green')),

                        TextEntry::make('missing_list')
                            ->label(fn () => 'Missing ('.count($this->missingIds()).')')
                            ->color('danger')
                            ->html()
                            ->state(fn () => ExchangeMath::stocktakingListHtml($this->missingIds(), 'red')),
                    ]),

                Section::make('Totals')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->components([
                        $this->totalEntry('total_available_quantity', 'Total Available Quantity', 'availableIds', 'quantity', 'success'),
                        $this->totalEntry('total_available_gweight', 'Total Available Gross Weight', 'availableIds', 'gweight', 'success'),
                        $this->totalEntry('total_available_pweight', 'Total Available Pure Weight', 'availableIds', 'pweight', 'success'),
                        $this->totalEntry('total_missing_quantity', 'Total Missing Quantity', 'missingIds', 'quantity', 'danger'),
                        $this->totalEntry('total_missing_gweight', 'Total Missing Gross Weight', 'missingIds', 'gweight', 'danger'),
                        $this->totalEntry('total_missing_pweight', 'Total Missing Pure Weight', 'missingIds', 'pweight', 'danger'),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2])
                    ->collapsed()
                    ->components([
                        TextEntry::make('creator')->label('Creator')
                            ->state(fn (MetalStocktaking $record) => fetchusername($record->creator)),
                    ]),
            ]);
    }

    protected function totalEntry(string $name, string $label, string $method, string $key, string $color): TextEntry
    {
        return TextEntry::make($name)
            ->label($label)
            ->weight('bold')
            ->color($color)
            ->state(function () use ($method, $key) {
                $value = ExchangeMath::stocktakingTotals($this->{$method}())[$key];

                return $key === 'quantity' ? (int) $value.' Pcs' : ExchangeMath::fmtWeight($value);
            });
    }
}
