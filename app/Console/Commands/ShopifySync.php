<?php

namespace App\Console\Commands;

use App\Services\ShopifyService;
use Illuminate\Console\Command;

class ShopifySync extends Command
{
    protected $signature = 'ej:shopify-sync';

    protected $description = 'Push queued barcode availability changes (tbl_availabilitychange) to Shopify';

    public function handle(ShopifyService $shopify): int
    {
        $this->info('Pushed '.$shopify->pushAvailabilityChanges().' availability change(s).');

        return self::SUCCESS;
    }
}
