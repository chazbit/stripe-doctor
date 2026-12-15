<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Application\Dto;

/** Every change provision tried, in order. One failure doesn't stop the rest. */
final readonly class ProvisionOutcome
{
    /** @param list<AppliedChange> $applied */
    public function __construct(public array $applied) {}

    public function failureCount(): int
    {
        return count(array_filter($this->applied, fn (AppliedChange $a) => ! $a->succeeded));
    }
}
