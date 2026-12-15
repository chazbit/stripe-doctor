<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

/** One Stripe product. `doctorKey` is the ProductSpec key this package tagged it with, if any. */
final readonly class ProductFact
{
    public function __construct(
        public string $id,
        public string $name,
        public bool $active,
        public ?string $doctorKey,
    ) {}
}
