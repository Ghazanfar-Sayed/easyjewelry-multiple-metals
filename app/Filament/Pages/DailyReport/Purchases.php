<?php

namespace App\Filament\Pages\DailyReport;

use App\Filament\Resources\Bills\BillResource;

/** dailyreport.php "Purchases" section (tbl_bill). */
class Purchases extends DocumentSection
{
    protected static ?string $heading = 'Purchases';

    protected static string $dbTable = 'tbl_bill';

    protected static string $detailsTable = 'tbl_bill_details';

    protected static string $detailsKey = 'bill_id';

    protected static string $idLabel = 'Bill #';

    protected function sectionRowActions(): array
    {
        return [
            self::open('View', fn (array $record) => BillResource::getUrl('view', ['record' => $record['_id']])),
            self::open('Edit', fn (array $record) => BillResource::getUrl('edit', ['record' => $record['_id']])),
        ];
    }
}
