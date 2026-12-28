<?php

namespace Darory\Dov\Laravel;

use Darory\Dov\DovClient;
use Darory\Dov\Laravel\Console\CheckCommand;
use Darory\Dov\Laravel\Http\WebhookController;
use Darory\Dov\Laravel\View\Player;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class DovServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/darory-dov.php', 'darory-dov');

        $this->app->singleton(DovManager::class, fn (): DovManager => new DovManager);
        $this->app->alias(DovManager::class, DovClient::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'darory-dov');
        Blade::component(Player::class, 'dov-player');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../../config/darory-dov.php' => config_path('darory-dov.php'),
            ], 'darory-dov-config');

            $this->commands([CheckCommand::class]);
        }

        if (config('darory-dov.webhook.enabled', true) && ! $this->app->routesAreCached()) {
            Route::post((string) config('darory-dov.webhook.path', 'darory-dov/webhook'), WebhookController::class)
                ->middleware((array) config('darory-dov.webhook.middleware', []))
                ->name('darory-dov.webhook');
        }
    }
}
