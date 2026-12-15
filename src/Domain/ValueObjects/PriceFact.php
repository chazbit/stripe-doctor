<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

use Chazbit\StripeDoctor\Domain\Functions\PriceLabelFns;


/** One Stripe price as read from the API. */
final readonly class PriceFact
{
    public function __construct(
        public string $id,
        public string $productId,
        public ?string $lookupKey,
        public bool $active,
        public ?int $unitAmount,
        public string $currency,
        public ?string $interval,      // null = one-time
        public int $intervalCount = 1,
    ) {}

    /** Charges exactly what the spec says, on the spec's schedule. */
    public function matches(ProductSpec $spec): bool
    {
        return $this->unitAmount === $spec->amountCents
            && strtolower($this->currency) === strtolower($spec->currency)
            && $this->interval === $spec->interval
            && ($this->interval === null || $this->intervalCount === 1);
    }

    public function label(): string
    {
        return PriceLabelFns::format($this->unitAmount, $this->currency, $this->interval, $this->intervalCount);
    }
}
