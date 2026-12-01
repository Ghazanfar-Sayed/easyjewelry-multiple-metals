<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Pages\Reports\SalesReport;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;

    /** The legacy card-header buttons: Sales By Item (the Sales Report's By Item tab) and the two entry forms. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('sales_by_item')->label('Sales By Item')->color('warning')->url(fn () => SalesReport::getUrl(['tab' => 'item']))
                ->visible(fn () => LegacyAccess::allows('salesreportbyitem')),
            CreateAction::make()
                ->label('Create Invoice')
                ->color('warning')
                ->visible(fn () => LegacyAccess::allows('createinvoice')),
            Action::make('create_invoice_wholesale')
                ->label('Create Invoice Wholesale')
                ->color('warning')
                ->url(fn () => InvoiceResource::getUrl('create-wholesale'))
                ->visible(fn () => LegacyAccess::allows('createinvoicewholesale')),
        ];
    }
}
