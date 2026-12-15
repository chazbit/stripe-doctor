<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects\Change;

/** The product's name (shown on receipts and the portal) differs from the spec. */
final readonly class RenameProduct implements Change
{
    public function __construct(
        public string $productId,
        public string $from,
        public string $to,
        public string $key,
    ) {}

    public function summary(): string
    {
        return "Rename product \"{$this->from}\" → \"{$this->to}\"";
    }
}
