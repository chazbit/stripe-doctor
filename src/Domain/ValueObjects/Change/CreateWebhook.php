<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects\Change;

use Chazbit\StripeDoctor\Domain\ValueObjects\WebhookSpec;

/** No endpoint at this URL: create it. Stripe shows its signing secret exactly once — at creation. */
final readonly class CreateWebhook implements Change
{
    public function __construct(public WebhookSpec $spec) {}

    public function summary(): string
    {
        $scope = $this->spec->connect ? 'connected accounts' : 'your account';

        return "Create webhook {$this->spec->url} ({$scope}; " . implode(', ', $this->spec->events) . ')';
    }
}
