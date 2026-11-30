<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Default interface language is Indonesian; the web middleware applies the visitor's choice.
        app()->setLocale('id');

        if ($this->app->environment('production')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        Gate::define('manage-users', fn (User $u) => $u->isAdmin());
        Gate::define('view-audit-log', fn (User $u) => $u->isAdmin());
        Gate::define('access-backoffice', fn (User $u) => $u->isStaff());

        // Brute-force / abuse protection.
        RateLimiter::for('login', fn ($request) => Limit::perMinute(10)->by($request->ip().'|'.strtolower((string) $request->input('email'))));
        RateLimiter::for('lookup', fn ($request) => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));
    }
}
