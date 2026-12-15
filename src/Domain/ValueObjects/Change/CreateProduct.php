<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects\Change;

use Chazbit\StripeDoctor\Domain\ValueObjects\ProductSpec;

/** No matching product exists: create it, with its price carrying the lookup key. */
final readonly class CreateProduct implements Change
{
    public function __construct(public ProductSpec $spec) {}

    public function summary(): string
    {
        return "Create product \"{$this->spec->name}\" with price {$this->spec->priceLabel()} ({$this->spec->lookupKey})";
    }
}
