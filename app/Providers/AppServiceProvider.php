<?php

namespace App\Providers;

use App\Game\Cards\CardRegistry;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // card data is read from JSON once per process
        $this->app->singleton(CardRegistry::class, fn () => CardRegistry::default());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
