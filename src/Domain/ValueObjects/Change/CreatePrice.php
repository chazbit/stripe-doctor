<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects\Change;

use Chazbit\StripeDoctor\Domain\ValueObjects\ProductSpec;

/**
 * The product exists but no active price on it charges what the spec says: create one, move the
 * lookup key to it, and archive the price that had the key (if any). Stripe prices can't be edited,
 * so this is how a price change happens. Existing subscriptions keep billing at the old price.
 */
final readonly class CreatePrice implements Change
{
    public function __construct(
        public string $productId,
        public string $productName,
        public ProductSpec $spec,
        public ?string $replacesPriceId = null,
        public ?string $replacesLabel = null,
    ) {}

    public function summary(): string
    {
        $line = "Create price {$this->spec->priceLabel()} on \"{$this->productName}\" ({$this->spec->lookupKey})";

        return $this->replacesPriceId === null
            ? $line
            : "{$line}, replacing {$this->replacesPriceId} ({$this->replacesLabel}) — existing subscribers stay on the old price";
    }
}
