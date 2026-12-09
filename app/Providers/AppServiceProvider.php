<?php

namespace App\Providers;

use App\Contracts\PostsMetalRevaluation;
use App\Filament\Support\FilamentSaveOnce;
use App\Services\Ai\AiClient;
use App\Services\Ai\AnthropicAiClient;
use App\Services\ChangeLog;
use App\Services\NullMetalRevaluationPosting;
use App\Services\ShopifyService;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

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

        // A Filament pop-up that creates something saves it once, also when the answer to Save is lost
        // on a slow connection and Save is pressed again (App\Filament\Support\FilamentSaveOnce).
        // Registered here, not in boot(): Livewire wires its component hooks up while it boots.
        Livewire::componentHook(FilamentSaveOnce::class);
    }

    public function boot(): void
    {
        // FTA plan F17: the system audit log — changes to settings, parties, users, roles, ... at the
        // connection, and logins / logouts / failed logins (the classic login logs its own failures)
        ChangeLog::register();
        Event::listen(Login::class, fn (Login $e) => ChangeLog::login('Login', (int) $e->user->getAuthIdentifier(), (string) ($e->user->username ?? '')));
        Event::listen(Logout::class, fn (Logout $e) => $e->user ? ChangeLog::login('Logout', (int) $e->user->getAuthIdentifier(), (string) ($e->user->username ?? '')) : null);
        Event::listen(Failed::class, fn (Failed $e) => ChangeLog::login('Failed login', $e->user ? (int) $e->user->getAuthIdentifier() : null,
            (string) ($e->credentials['useremail'] ?? $e->credentials['email'] ?? '')));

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
