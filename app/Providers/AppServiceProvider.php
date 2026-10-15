<?php

namespace App\Providers;

use App\Services\ShopifyService;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SiteConfig::class);
        $this->app->singleton(ShopifyService::class);
        $this->app->singleton(ClosingDate::class);
    }

    public function boot(): void
    {
        // Role permissions as abilities: $user->can('invoice.print'), @can('invoice.print'),
        // ->authorize('invoice.print'). Other abilities (model policies) are left alone.
        Gate::before(fn ($user, $ability) => is_string($ability) && Permissions::exists($ability) ? LegacyAccess::can($ability, $user) : null);

        // Every view receives the variables the legacy config/main.php and
        // includes/header.php used to define ($company_name, $weight_accuracy,
        // $sessionbranch, $rowuser, ...). See App\Support\Legacy::vars().
        // Variables explicitly passed by a controller/include always win.
        View::composer('*', function ($view) {
            $view->with(array_diff_key(Legacy::vars(), $view->getData()));
        });
    }
}
