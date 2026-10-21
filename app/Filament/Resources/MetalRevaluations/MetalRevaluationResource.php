<?php

namespace App\Filament\Resources\MetalRevaluations;

use App\Filament\Resources\MetalRevaluations\Pages\CreateMetalRevaluation;
use App\Filament\Resources\MetalRevaluations\Pages\CreateNonBarcodeRevaluation;
use App\Filament\Resources\MetalRevaluations\Pages\ListMetalRevaluations;
use App\Filament\Resources\MetalRevaluations\Pages\ViewMetalRevaluation;
use App\Filament\Resources\MetalRevaluations\Tables\MetalRevaluationsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\MetalRevaluation;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use UnitEnum;

/**
 * The panel twin of the classic /metalrevaluation grid, /viewmetalrevaluations list and
 * /viewmetalrevaluation document view (port-era feature, no legacy file).
 *
 * A Resource rather than a bare Page because a revaluation is a dated document users list,
 * filter by branch and date, and open — and `use HasPermissions` is what makes the role form,
 * the branch filter, the delete action and the Log button work without bespoke code.
 *
 * "create" is a CUSTOM resource page, not a CreateRecord with a Repeater: the grid loads up to
 * MetalRevaluationWriter::MAX_ROWS pieces at once, which a Repeater cannot carry.
 */
class MetalRevaluationResource extends Resource
{
    use HasPermissions;

    /** Role permissions metal_revaluation.view / .create / .delete / .approve / .print. */
    protected static string $permission = 'metal_revaluation';

    protected static ?string $model = MetalRevaluation::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon

    protected static string|UnitEnum|null $navigationGroup = 'Metal Revaluations';

    protected static ?string $modelLabel = 'revaluation';

    protected static ?string $pluralModelLabel = 'Metal Revaluations';

    protected static ?string $navigationLabel = 'View Revaluations';

    protected static ?int $navigationSort = 1;

    /** Same rule as the legacy-style sidebar. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewmetalrevaluations');
    }

    public static function table(Table $table): Table
    {
        return MetalRevaluationsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMetalRevaluations::route('/'),
            'create' => CreateMetalRevaluation::route('/create'),
            'create-non-barcode' => CreateNonBarcodeRevaluation::route('/create-non-barcode'),
            'view' => ViewMetalRevaluation::route('/{record}'),
        ];
    }
}
