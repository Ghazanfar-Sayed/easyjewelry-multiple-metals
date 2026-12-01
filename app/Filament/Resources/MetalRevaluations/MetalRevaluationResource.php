<?php

namespace App\Filament\Resources\MetalRevaluations;

use App\Filament\Resources\MetalRevaluations\Pages\CreateMetalRevaluation;
use App\Filament\Resources\MetalRevaluations\Pages\CreateNonBarcodeRevaluation;
use App\Filament\Resources\MetalRevaluations\Pages\EditMetalRevaluation;
use App\Filament\Resources\MetalRevaluations\Pages\EditNonBarcodeRevaluation;
use App\Filament\Resources\MetalRevaluations\Pages\ListMetalRevaluations;
use App\Filament\Resources\MetalRevaluations\Pages\ViewMetalRevaluation;
use App\Filament\Resources\MetalRevaluations\Tables\MetalRevaluationsTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\MetalRevaluation;
use App\Services\MetalRevaluationWriter as W;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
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
            // a DRAFT reopened in its grid (classic /metalrevaluation?id=, /metalrevaluationnonbarcode?id=)
            'edit' => EditMetalRevaluation::route('/{record}/edit'),
            'edit-non-barcode' => EditNonBarcodeRevaluation::route('/{record}/edit-non-barcode'),
        ];
    }

    /**
     * Which grid a draft belongs to. Each entry page saves one kind only, so a draft with no
     * barcoded line but a non-barcoded one is a non-barcoded revaluation; anything else is barcoded.
     */
    public static function draftKind(int|string $id): int
    {
        $kinds = DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $id)
            ->distinct()->pluck('barcodeable')->map(fn ($kind) => (int) $kind)->all();

        return ! in_array(W::KIND_BARCODE, $kinds, true) && in_array(W::KIND_NONBARCODE, $kinds, true)
            ? W::KIND_NONBARCODE
            : W::KIND_BARCODE;
    }

    /** The Filament edit page of a draft, in the grid of its kind. */
    public static function editUrl(int|string $id): string
    {
        return static::getUrl(static::draftKind($id) === W::KIND_NONBARCODE ? 'edit-non-barcode' : 'edit', ['record' => $id]);
    }
}
