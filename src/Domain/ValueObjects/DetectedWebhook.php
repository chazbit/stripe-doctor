<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

/**
 * A webhook route the app already exposes through a library such as Cashier. The doctor can check
 * it with nothing defined, because the library says where it listens and which events it needs.
 */
final readonly class DetectedWebhook
{
    /** @param list<string> $events event types the library handles */
    public function __construct(
        public string $owner,             // shown in messages, e.g. "Cashier"
        public string $url,
        public array $events,
        public string $createWith,        // the command that creates the endpoint, e.g. "php artisan cashier:webhook"
        public string $secretEnv,         // env var that holds the signing secret, e.g. "STRIPE_WEBHOOK_SECRET"
        public bool $secretConfigured,
    ) {}

    /** False for http:// addresses such as http://localhost, which Stripe's servers can't be expected to reach. */
    public function looksPublic(): bool
    {
        return str_starts_with($this->url, 'https://');
    }
}
