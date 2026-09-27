<?php

namespace App\Filament\Resources\Bills\Pages;

use App\Filament\Support\BillMath;

/**
 * "Metal Purchases > Enter Bill Wholesale" (legacy enterbillwholesale.php):
 * same document, making entered per gram (unit making × gross weight) and the
 * amounts derived from it.
 */
class CreateBillWholesale extends CreateBill
{
    protected static ?string $title = 'Enter Bill Wholesale';

    protected static string $variant = BillMath::WHOLESALE;

    protected static string $legacyPage = 'enterbillwholesale';
}
