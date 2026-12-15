<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Application\Dto;

use Chazbit\StripeDoctor\Domain\ValueObjects\Change\Change;
use Chazbit\StripeDoctor\Domain\ValueObjects\DesiredState;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;

/**
 * What `stripe:provision` would do to this account, before it does anything.
 * $refusal is set when it must not run at all (a live key from the wrong account).
 */
final readonly class ProvisionPlan
{
    /** @param list<Change> $changes */
    public function __construct(
        public DesiredState $want,
        public StripeSnapshot $have,
        public array $changes,
        public ?string $refusal,
    ) {}

    public function isEmpty(): bool
    {
        return $this->changes === [];
    }

    public function isLive(): bool
    {
        return $this->have->livemode;
    }

    public function accountId(): string
    {
        return $this->have->accountId;
    }
}
