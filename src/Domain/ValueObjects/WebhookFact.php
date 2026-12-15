<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

/**
 * One webhook endpoint. `scope` is 'account' or 'connect' only when stripe:provision created it
 * (Stripe doesn't report the connect flag back); null means "made by hand, unknown".
 */
final readonly class WebhookFact
{
    /** @param list<string> $events */
    public function __construct(
        public string $id,
        public string $url,
        public array $events,
        public bool $enabled,
        public ?string $scope = null,
        public ?string $apiVersion = null,
    ) {}

    public function receives(string $event): bool
    {
        return in_array('*', $this->events, true) || in_array($event, $this->events, true);
    }
}
