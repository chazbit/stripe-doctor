<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Tests;

use Chazbit\StripeDoctor\Infrastructure\Providers\StripeDoctorServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

/** A bare Laravel app with only this package installed, the way a new user's app sees it. */
abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [StripeDoctorServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.url', 'https://acme.test');
    }
}
