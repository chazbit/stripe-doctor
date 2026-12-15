<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Application\Dto;

use Chazbit\StripeDoctor\Domain\ValueObjects\CheckResult;
use Chazbit\StripeDoctor\Domain\ValueObjects\DetectedWebhook;

/** What the webhook detectors found, plus one failed check for each detector that crashed. */
final readonly class WebhookDetection
{
    /**
     * @param list<DetectedWebhook> $webhooks
     * @param list<CheckResult>     $failures
     */
    public function __construct(
        public array $webhooks,
        public array $failures,
    ) {}
}
