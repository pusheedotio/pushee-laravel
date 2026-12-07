<?php

declare(strict_types=1);

namespace Pushee\Laravel\Tests;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Pushee\Laravel\PusheeManager;
use Pushee\Laravel\PusheeServiceProvider;

final class ServiceProviderTest extends TestCase
{
    public function test_the_config_is_merged_and_publishable(): void
    {
        $this->assertSame('default', config('pushee.default'));
        $this->assertSame(2, config('pushee.max_retries'));
        $this->assertSame('key', config('pushee.routing.fallback'));

        $paths = ServiceProvider::pathsToPublish(PusheeServiceProvider::class, 'pushee-config');
        $this->assertCount(1, $paths);
        $this->assertFileExists(array_key_first($paths));
    }

    public function test_the_manager_is_a_singleton(): void
    {
        $this->assertSame(app(PusheeManager::class), app('pushee'));
    }

    public function test_no_webhook_route_without_a_path(): void
    {
        $this->assertFalse(Route::has('pushee.webhook'));
        $this->post('/pushee/webhook')->assertNotFound();
    }
}
