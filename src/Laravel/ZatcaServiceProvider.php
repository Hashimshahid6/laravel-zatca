<?php

declare(strict_types=1);

namespace Hashim\Zatca\Laravel;

use Illuminate\Support\ServiceProvider;

class ZatcaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/zatca.php', 'zatca');

        $this->app->singleton(ZatcaManager::class, fn ($app) => new ZatcaManager(
            (string) $app['config']->get('zatca.seller_name'),
            (string) $app['config']->get('zatca.vat_number'),
        ));
        $this->app->alias(ZatcaManager::class, 'zatca');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../../config/zatca.php' => config_path('zatca.php'),
            ], 'zatca-config');
        }
    }
}
