<?php

namespace App\Filament\Pages\Barcodes;

use App\Filament\Resources\Barcodes\BarcodeResource;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/**
 * The label-printing half of viewbarcodes.php: the legacy page carried
 * includes/barcodeprintingsetup.php, a checkbox per row, a Zebra Browser Print
 * device picker and a "Print" button that built the ZPL in the browser.
 *
 * Filament tables cannot host that DOM, so the "Print labels" bulk action of
 * BarcodeResource hands the selected ids to this page (?ids=1,2,3), which renders
 * exactly the rows the legacy JavaScript scraped and runs the very same
 * generatezplandprint() (resources/views/filament/pages/barcodes/zebra-print.blade.php).
 *
 * Legacy quirk preserved: viewbarcodes.php had no location <select> on its rows, so
 * the location field of its labels was always empty — it stays empty here. The
 * location is shown on screen for reference only. Labels printed from the
 * "Print batch" page (barcodeitemsshow.php) do carry the location, as they did.
 */
class PrintLabels extends Page
{
    protected static string|BackedEnum|null $navigationIcon = null;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Print Barcode Labels';

    protected static ?string $slug = 'barcodes/print-labels';

    protected string $view = 'filament.pages.barcodes.print-labels';

    /** Comma-separated tbl_item_barcode ids, handed over by the bulk action. */
    #[Url(as: 'ids')]
    public ?string $ids = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewbarcodes');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Metal Barcodes')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->url(fn (): string => BarcodeResource::getUrl('index')),
        ];
    }

    /** @return array<int> */
    public function selectedIds(): array
    {
        return collect(explode(',', (string) $this->ids))
            ->map(fn ($id) => (int) trim((string) $id))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The selected barcodes, branch-scoped like every legacy barcode list.
     *
     * @return array<int, array<string, mixed>>
     */
    public function labels(): array
    {
        $ids = $this->selectedIds();

        if ($ids === []) {
            return [];
        }

        $query = DB::table('tbl_item_barcode')->whereIn('id', $ids);
        branch_scope($query, 'branch', Legacy::sessionBranch());

        $weightAccuracy = (int) cfg('weight_accuracy');

        $rows = [];
        $count = 0;

        foreach ($query->orderBy('id')->get() as $row) {
            $count++;

            $rows[] = [
                'id' => (int) $row->id,
                'count' => $count,
                'barcode' => (string) $row->barcode,
                'item_code' => (string) fetchitemcode($row->item_id),
                'description' => (string) $row->description,
                // the legacy label printed the raw input value, not a formatted one
                'gweighttag' => (string) $row->gweighttag,
                'gweighttag_display' => number_format((float) $row->gweighttag, $weightAccuracy),
                'remarks' => (string) $row->remarks,
                'location' => ((int) $row->location !== 0) ? (string) fetchlocationcode($row->location) : 'Unspecified',
                'branch' => (string) fetchbranchname($row->branch),
            ];
        }

        return $rows;
    }
}
