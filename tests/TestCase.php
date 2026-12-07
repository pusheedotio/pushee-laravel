<?php

declare(strict_types=1);

namespace Pushee\Laravel\Tests;

use Illuminate\Support\Sleep;
use Orchestra\Testbench\TestCase as Orchestra;
use Pushee\Laravel\Facades\Pushee;
use Pushee\Laravel\PusheeServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
    }

    protected function getPackageProviders($app): array
    {
        return [PusheeServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Pushee' => Pushee::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('pushee.projects.default', [
            'api_key' => 'sk_test_default',
            'identity_secret' => 'identity-secret',
            'webhook_secret' => 'whsec_KEEP_THIS_ON_YOUR_SERVER_0123456789abcdef',
        ]);
        $app['config']->set('pushee.projects.marketing', [
            'api_key' => 'sk_test_marketing',
        ]);
        $app['config']->set('cache.default', 'array');
    }
}
