<?php

namespace App\Providers;

use App\Contracts\PostsMetalRevaluation;
use App\Services\Ai\AiClient;
use App\Services\Ai\AnthropicAiClient;
use App\Services\NullMetalRevaluationPosting;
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

        // Release 1 of Metal Revaluation moves stock but posts nothing to the ledger; release 2
        // swaps this binding for the tbl_journal gain / loss posting.
        $this->app->bind(PostsMetalRevaluation::class, NullMetalRevaluationPosting::class);

        // AI Assistant: the Anthropic API (tests bind a fake client)
        $this->app->bind(AiClient::class, AnthropicAiClient::class);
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
