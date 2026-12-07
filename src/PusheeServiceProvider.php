<?php

declare(strict_types=1);

namespace Pushee\Laravel;

use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\ServiceProvider;
use Pushee\Laravel\Http\Controllers\WebhookController;
use Pushee\Laravel\Http\Middleware\VerifyPusheeSignature;

class PusheeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/pushee.php', 'pushee');

        $this->app->singleton(PusheeManager::class);
        $this->app->alias(PusheeManager::class, 'pushee');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/pushee.php' => $this->app->configPath('pushee.php')], 'pushee-config');
        }

        Notification::resolved(function (ChannelManager $channels): void {
            $channels->extend('pushee', fn ($app) => $app->make(PusheeChannel::class));
        });

        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('pushee.signature', VerifyPusheeSignature::class);

        $path = $this->app->make('config')->get('pushee.webhooks.path');

        if (is_string($path) && trim($path, '/') !== '' && ! ($this->app instanceof CachesRoutes && $this->app->routesAreCached())) {
            $router->post(trim($path, '/'), WebhookController::class)
                ->middleware([...(array) $this->app->make('config')->get('pushee.webhooks.middleware', []), 'pushee.signature'])
                ->name('pushee.webhook');
        }
    }
}
