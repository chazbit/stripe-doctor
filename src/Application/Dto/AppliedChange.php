<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Application\Dto;

use Chazbit\StripeDoctor\Domain\ValueObjects\Change\Change;

/** One change after provision tried it: what Stripe said, or why it failed. */
final readonly class AppliedChange
{
    public function __construct(
        public Change $change,
        public bool $succeeded,
        public string $message,
    ) {}

    public static function succeeded(Change $change, string $message): self
    {
        return new self($change, true, $message);
    }

    public static function failed(Change $change, string $error): self
    {
        return new self($change, false, $change->summary() . ' — ' . $error);
    }
}
