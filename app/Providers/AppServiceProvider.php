<?php

namespace App\Providers;

use App\Services\ShopifyService;
use App\Services\SiteConfig;
use App\Support\Legacy;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SiteConfig::class);
        $this->app->singleton(ShopifyService::class);
    }

    public function boot(): void
    {
        // Every view receives the variables the legacy config/main.php and
        // includes/header.php used to define ($company_name, $weight_accuracy,
        // $sessionbranch, $rowuser, ...). See App\Support\Legacy::vars().
        // Variables explicitly passed by a controller/include always win.
        View::composer('*', function ($view) {
            $view->with(array_diff_key(Legacy::vars(), $view->getData()));
        });
    }
}
