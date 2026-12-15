<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

use InvalidArgumentException;

/**
 * A webhook endpoint that must exist, be enabled, and receive at least these events.
 *
 * `connect` = true means "events from connected accounts". Stripe accepts that flag when an
 * endpoint is created but never reports it back, so the doctor can only confirm it for endpoints
 * `stripe:provision` created (it tags them); for hand-made ones it's on the manual checklist.
 */
final readonly class WebhookSpec
{
    /** @param list<string> $events */
    public function __construct(
        public string $url,
        public array $events,
        public bool $connect = false,
        public string $description = '',
        public ?string $apiVersion = null,
        public ?string $secretEnv = null,   // e.g. STRIPE_BILLING_WEBHOOK_SECRET — printed with the secret when created
    ) {
        if (! str_starts_with($url, 'https://')) {
            throw new InvalidArgumentException("Webhook URL must be https:// — got '{$url}'. (Is APP_URL set?)");
        }
        if ($events === []) {
            throw new InvalidArgumentException("Webhook {$url} needs at least one event.");
        }
    }

    public function scope(): string
    {
        return $this->connect ? 'connect' : 'account';
    }
}
