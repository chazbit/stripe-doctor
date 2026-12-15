<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects\Change;

use Chazbit\StripeDoctor\Domain\ValueObjects\ProductSpec;

/**
 * A price you made by hand already charges exactly the right amount — give it the lookup key
 * (and tag its product) instead of creating a duplicate.
 */
final readonly class AdoptPrice implements Change
{
    public function __construct(
        public string $priceId,
        public string $productId,
        public string $productName,
        public ProductSpec $spec,
    ) {}

    public function summary(): string
    {
        return "Tag existing price {$this->priceId} ({$this->spec->priceLabel()} on \"{$this->productName}\") with lookup key {$this->spec->lookupKey}";
    }
}
