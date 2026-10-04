<?php

namespace App\Filament\Resources\Invoices;

use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\CreateInvoiceWholesale;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Filament\Resources\Invoices\Tables\InvoicesTable;
use App\Filament\Resources\Support\HasPermissions;
use App\Models\Invoice;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Filament replacement for viewinvoices.php ("Metal Sales > View Invoices") plus the entry
 * pages createinvoice.php, createinvoicewholesale.php and editinvoice.php.
 */
class InvoiceResource extends Resource
{
    use HasPermissions;

    /** Role permissions invoice.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'invoice';

    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Metal Sales';

    protected static ?string $modelLabel = 'invoice';

    protected static ?string $pluralModelLabel = 'Metal Sales';

    protected static ?string $navigationLabel = 'View Invoices';

    protected static ?int $navigationSort = 1;

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewinvoices.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewinvoices');
    }

    /** The create pages pick their own flavour; the resource form serves the edit page. */
    public static function form(Schema $schema): Schema
    {
        return InvoiceForm::configure($schema, $schema->getOperation() === 'edit' ? InvoiceForm::EDIT : InvoiceForm::RETAIL);
    }

    public static function table(Table $table): Table
    {
        return InvoicesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoices::route('/'),
            'create' => CreateInvoice::route('/create'),
            'create-wholesale' => CreateInvoiceWholesale::route('/create-wholesale'),
            'view' => ViewInvoice::route('/{record}'),
            'edit' => EditInvoice::route('/{record}/edit'),
        ];
    }
}
