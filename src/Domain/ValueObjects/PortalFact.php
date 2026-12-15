<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

/** The account's default Customer Portal configuration: its id and its fingerprint. */
final readonly class PortalFact
{
    public function __construct(
        public string $id,
        public PortalFingerprint $fingerprint,
    ) {}
}
