<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Infrastructure\Providers;

use Chazbit\StripeDoctor\Application\Ports\DesiredStateSource;
use Chazbit\StripeDoctor\Application\Ports\PriceIdResolver;
use Chazbit\StripeDoctor\Application\Ports\StripeAccountPort;
use Chazbit\StripeDoctor\Application\Services\DoctorService;
use Chazbit\StripeDoctor\Application\Services\ProvisionService;
use Chazbit\StripeDoctor\Infrastructure\Gateways\CachedPriceIdResolver;
use Chazbit\StripeDoctor\Infrastructure\Gateways\StripeApiAccountGateway;
use Chazbit\StripeDoctor\Infrastructure\Support\CashierWebhookDetector;
use Chazbit\StripeDoctor\Infrastructure\Support\ConfigDesiredStateSource;
use Chazbit\StripeDoctor\Infrastructure\Support\StripeSecretFns;
use Chazbit\StripeDoctor\Ui\Console\StripeDoctorCommand;
use Chazbit\StripeDoctor\Ui\Console\StripeProvisionCommand;
use Illuminate\Support\ServiceProvider;

/**
 * Auto-discovered (composer.json → extra.laravel.providers), so `composer require` is the install.
 *
 * Apps can override three things from their own service provider:
 *   - bind DesiredStateSource to build the desired state from their own config
 *   - tag ExtraCheck implementations with 'stripe-doctor.checks'
 *   - tag WebhookDetector implementations with 'stripe-doctor.webhook-detectors'
 */
final class StripeDoctorServiceProvider extends ServiceProvider
{
    public const EXTRA_CHECKS_TAG      = 'stripe-doctor.checks';
    public const WEBHOOK_DETECTORS_TAG = 'stripe-doctor.webhook-detectors';

    private const CONFIG_FILE = __DIR__ . '/../../../config/stripe-doctor.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG_FILE, 'stripe-doctor');

        // The key: this package's own setting first, then the two places an app may already keep it.
        $this->app->singleton(StripeAccountPort::class, fn () => new StripeApiAccountGateway(
            secretKey: StripeSecretFns::firstFilled([
                config('stripe-doctor.secret'),
                config('cashier.secret'),
                config('services.stripe.secret'),
            ]),
            apiVersion: (string) config('stripe-doctor.api_version', '2025-06-30.basil'),
        ));

        $this->app->bindIf(DesiredStateSource::class, fn () => new ConfigDesiredStateSource(config('stripe-doctor.state')));

        $this->app->singleton(PriceIdResolver::class, fn ($app) => new CachedPriceIdResolver(
            stripe:     $app->make(StripeAccountPort::class),
            cache:      $app->make('cache.store'),
            ttlSeconds: (int) config('stripe-doctor.price_cache_seconds', 600),
        ));

        $this->app->bind(CashierWebhookDetector::class, fn ($app) => new CashierWebhookDetector(
            router: $app->make('router'),
            url:    $app->make('url'),
            config: $app->make('config'),
        ));
        $this->app->tag([CashierWebhookDetector::class], self::WEBHOOK_DETECTORS_TAG);

        $this->app->bind(ProvisionService::class, fn ($app) => new ProvisionService(
            stripe: $app->make(StripeAccountPort::class),
            source: $app->make(DesiredStateSource::class),
            prices: $app->make(PriceIdResolver::class),
        ));

        $this->app->bind(DoctorService::class, fn ($app) => new DoctorService(
            stripe:           $app->make(StripeAccountPort::class),
            source:           $app->make(DesiredStateSource::class),
            extraChecks:      $app->tagged(self::EXTRA_CHECKS_TAG),
            appIsProduction:  $app->isProduction(),
            webhookDetectors: $app->tagged(self::WEBHOOK_DETECTORS_TAG),
        ));
    }

    public function boot(): void
    {
        $this->publishes([self::CONFIG_FILE => config_path('stripe-doctor.php')], 'stripe-doctor-config');

        if ($this->app->runningInConsole()) {
            $this->commands([StripeProvisionCommand::class, StripeDoctorCommand::class]);
        }
    }
}
