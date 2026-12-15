<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Application\Ports;

use Chazbit\StripeDoctor\Domain\ValueObjects\DetectedWebhook;

/**
 * Finds webhook routes the app already exposes through a library (Cashier is built in), so the
 * doctor can check them without anything being defined. Tag implementations with
 * 'stripe-doctor.webhook-detectors' in a service provider.
 */
interface WebhookDetector
{
    /** @return list<DetectedWebhook> empty when the library isn't installed */
    public function detect(): array;
}
