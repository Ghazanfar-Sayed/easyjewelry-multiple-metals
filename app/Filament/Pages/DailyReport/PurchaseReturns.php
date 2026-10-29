<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;

/** dailyreport.php "Purchase Returns" section (tbl_purchase_return). */
class PurchaseReturns extends DocumentSection
{
    protected static ?string $heading = 'Purchase Returns';

    protected static string $dbTable = 'tbl_purchase_return';

    protected static string $detailsTable = 'tbl_purchase_return_details';

    protected static string $detailsKey = 'purchasereturn_id';

    protected static string $idLabel = 'Purchase Return #';

    protected function sectionRowActions(): array
    {
        return [
            self::open('View', fn (array $record) => PurchaseReturnResource::getUrl('view', ['record' => $record['_id']])),
            self::open('Edit', fn (array $record) => PurchaseReturnResource::getUrl('edit', ['record' => $record['_id']])),
        ];
    }
}
