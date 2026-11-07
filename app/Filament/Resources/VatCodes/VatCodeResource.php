<?php

namespace App\Filament\Resources\VatCodes;

use App\Filament\Resources\Support\HasPermissions;
use App\Filament\Resources\VatCodes\Pages\CreateVatCode;
use App\Filament\Resources\VatCodes\Pages\EditVatCode;
use App\Filament\Resources\VatCodes\Pages\ListVatCodes;
use App\Filament\Resources\VatCodes\Schemas\VatCodeForm;
use App\Filament\Resources\VatCodes\Tables\VatCodesTable;
use App\Models\VatCode;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * VAT codes (classic viewvatcodes + modals/modaladdvatcode / modaleditvatcode): the VAT code of a
 * metal item (tbl_item.vat_code_id), which sets the item's taxable flag (App\Models\VatCode).
 */
class VatCodeResource extends Resource
{
    use HasPermissions;

    /** Role permissions vat_code.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'vat_code';

    protected static ?string $model = VatCode::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Items';

    protected static ?string $modelLabel = 'VAT code';

    protected static ?string $pluralModelLabel = 'VAT Codes';

    protected static ?string $navigationLabel = 'VAT Codes';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'code';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewvatcodes');
    }

    public static function form(Schema $schema): Schema
    {
        return VatCodeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VatCodesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVatCodes::route('/'),
            'create' => CreateVatCode::route('/create'),
            'edit' => EditVatCode::route('/{record}/edit'),
        ];
    }
}
