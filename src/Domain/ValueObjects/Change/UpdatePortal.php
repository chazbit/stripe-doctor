<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects\Change;

use Chazbit\StripeDoctor\Domain\ValueObjects\PortalSpec;

/** Create or update the default Customer Portal configuration. */
final readonly class UpdatePortal implements Change
{
    /** @param list<string> $differences fingerprint keys that differ (empty when creating) */
    public function __construct(
        public ?string $configurationId,
        public PortalSpec $spec,
        public array $differences = [],
    ) {}

    public function summary(): string
    {
        return $this->configurationId === null
            ? 'Create the default Customer Portal configuration'
            : 'Update the Customer Portal (' . implode(', ', $this->differences) . ')';
    }
}
