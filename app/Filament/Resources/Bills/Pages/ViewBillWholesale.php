<?php

namespace App\Filament\Resources\Bills\Pages;

/**
 * Read-only "View Bill Wholesale" (legacy viewbillwholesale.php, ViewbillwholesaleController).
 *
 * Same card as ViewBill plus the three wholesale extras of the legacy page: the "Unit Making"
 * line column, the "Subtotal Making" total and the per-line count of pieces that can no longer
 * be touched (the legacy $rownotavailable->tid: layaway = 1, available = 1 or soldtoshopify = 1).
 */
class ViewBillWholesale extends ViewBill
{
    protected static bool $wholesale = true;

    protected static array $legacyPages = ['viewbillwholesale', 'viewbills'];
}
