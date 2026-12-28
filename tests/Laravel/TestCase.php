<?php

namespace Darory\Dov\Tests\Laravel;

use Darory\Dov\Laravel\DovServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [DovServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('darory-dov.api_key', 'key');
        $app['config']->set('darory-dov.webhook.secret', 'hook-secret');
    }
}
