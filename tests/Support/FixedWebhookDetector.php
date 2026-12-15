<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Tests\Support;

use Chazbit\StripeDoctor\Application\Ports\WebhookDetector;
use Chazbit\StripeDoctor\Domain\ValueObjects\DetectedWebhook;
use RuntimeException;

/** A WebhookDetector that returns what it was given, or crashes when told to. */
final class FixedWebhookDetector implements WebhookDetector
{
    /** @param list<DetectedWebhook> $detected */
    public function __construct(private readonly array $detected, private readonly bool $crashes = false) {}

    public function detect(): array
    {
        if ($this->crashes) {
            throw new RuntimeException('route cache is broken (test)');
        }

        return $this->detected;
    }
}
