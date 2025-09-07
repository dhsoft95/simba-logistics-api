<?php
// app/Providers/AppServiceProvider.php - Simplified

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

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
        // Basic Passport configuration
        Passport::tokensExpireIn(now()->addDays(30));
    }
}
