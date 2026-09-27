<?php

namespace App\Filament\Resources\Bills\Pages;

use App\Filament\Support\BillMath;

/**
 * "Metal Purchases > Edit Bill Wholesale" (legacy editbillwholesale.php).
 *
 * Unlike the retail page this one may edit a bill with sold pieces: those rows are
 * shown read-only, keep their ids and are never deleted / re-inserted, and their
 * line can neither be removed nor shrink below the sold count.
 */
class EditBillWholesale extends EditBill
{
    protected static ?string $title = 'Edit Bill Wholesale';

    protected static string $variant = BillMath::WHOLESALE;

    protected static string $legacyPage = 'editbillwholesale';

    protected function isLocked(): bool
    {
        return false;
    }
}
