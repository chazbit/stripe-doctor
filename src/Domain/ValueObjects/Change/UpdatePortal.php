<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects\Change;

use Chazbit\StripeDoctor\Domain\ValueObjects\PortalSpec;

/** Bring the account's default Customer Portal configuration in line. It has to exist already: the API can't create the first one. */
final readonly class UpdatePortal implements Change
{
    /** @param list<string> $differences fingerprint keys that differ */
    public function __construct(
        public string $configurationId,
        public PortalSpec $spec,
        public array $differences = [],
    ) {}

    public function summary(): string
    {
        return 'Update the Customer Portal (' . implode(', ', $this->differences) . ')';
    }
}
