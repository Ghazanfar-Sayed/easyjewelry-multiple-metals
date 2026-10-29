<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\SalesReturns\SalesReturnResource;

/** dailyreport.php "Sales Returns" section (tbl_sales_return). */
class SalesReturns extends DocumentSection
{
    protected static ?string $heading = 'Sales Returns';

    protected static string $dbTable = 'tbl_sales_return';

    protected static string $detailsTable = 'tbl_sales_return_details';

    protected static string $detailsKey = 'salesreturn_id';

    protected static string $idLabel = 'Sales Return #';

    protected function sectionRowActions(): array
    {
        return [
            self::open('View', fn (array $record) => SalesReturnResource::getUrl('view', ['record' => $record['_id']])),
            self::open('Edit', fn (array $record) => SalesReturnResource::getUrl('edit', ['record' => $record['_id']])),
        ];
    }
}
