<?php

namespace LaravelDiscounts;

use Illuminate\Support\ServiceProvider;
use LaravelDiscounts\Services\DiscountService;

class DiscountServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/discounts.php',
            'discounts'
        );

        $this->app->singleton(DiscountService::class, function ($app) {
            return new DiscountService();
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Publish migrations
        $this->publishes([
            __DIR__ . '/../database/migrations' => database_path('migrations'),
        ], 'discounts-migrations');

        // Publish config
        $this->publishes([
            __DIR__ . '/../config/discounts.php' => config_path('discounts.php'),
        ], 'discounts-config');

        // Load migrations
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }
}
