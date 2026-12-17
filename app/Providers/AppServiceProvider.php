<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Permissions are the legacy string codes ('correspondence.edit'), so 'can:' resolves them directly.
        Gate::before(fn ($user, string $ability) => $user->hasPermission($ability));
    }
}
