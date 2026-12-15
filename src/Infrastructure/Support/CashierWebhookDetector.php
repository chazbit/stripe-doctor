<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Infrastructure\Support;

use Chazbit\StripeDoctor\Application\Ports\WebhookDetector;
use Chazbit\StripeDoctor\Domain\ValueObjects\DetectedWebhook;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Routing\Router;

/**
 * Laravel Cashier (Stripe), found by its named route `cashier.webhook`. Cashier itself is not a
 * dependency of this package: when it isn't installed the route doesn't exist and nothing is detected.
 *
 * Cashier only checks Stripe's signature when `cashier.webhook.secret` is set (its WebhookController
 * adds the middleware conditionally), which is why an empty secret is reported.
 */
final class CashierWebhookDetector implements WebhookDetector
{
    public const ROUTE = 'cashier.webhook';

    /**
     * Used only when `cashier.webhook.events` is empty. Copied from
     * Laravel\Cashier\Console\WebhookCommand::DEFAULT_EVENTS (Cashier 16.x, read 2026-12-15).
     */
    public const DEFAULT_EVENTS = [
        'customer.subscription.created',
        'customer.subscription.updated',
        'customer.subscription.deleted',
        'customer.updated',
        'customer.deleted',
        'payment_method.automatically_updated',
        'invoice.payment_action_required',
        'invoice.payment_succeeded',
    ];

    public function __construct(
        private readonly Router $router,
        private readonly UrlGenerator $url,
        private readonly Repository $config,
    ) {}

    public function detect(): array
    {
        if (! $this->router->has(self::ROUTE)) {
            return [];
        }

        $configured = array_values(array_filter((array) $this->config->get('cashier.webhook.events', []), 'is_string'));

        return [new DetectedWebhook(
            owner:            'Cashier',
            url:              $this->url->route(self::ROUTE),
            events:           $configured !== [] ? $configured : self::DEFAULT_EVENTS,
            createWith:       'php artisan cashier:webhook',
            secretEnv:        'STRIPE_WEBHOOK_SECRET',
            secretConfigured: StripeSecretFns::isFilled($this->config->get('cashier.webhook.secret')),
        )];
    }
}
