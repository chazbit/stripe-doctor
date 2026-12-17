<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Application\Dto;

use Chazbit\StripeDoctor\Domain\ValueObjects\Change\Change;
use Chazbit\StripeDoctor\Domain\ValueObjects\DesiredState;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;

/**
 * What `stripe:provision` would do to this account, before it does anything.
 * $refusal is set when it must not run at all (a live key from the wrong account).
 * $manualSteps are things only a person can do in the Stripe Dashboard; the account can't match until they're done.
 */
final readonly class ProvisionPlan
{
    /**
     * @param list<Change> $changes
     * @param list<string> $manualSteps
     */
    public function __construct(
        public DesiredState $want,
        public StripeSnapshot $have,
        public array $changes,
        public ?string $refusal,
        public array $manualSteps = [],
    ) {}

    /** Nothing for provision to change. The account still doesn't match if needsAPerson(). */
    public function isEmpty(): bool
    {
        return $this->changes === [];
    }

    public function needsAPerson(): bool
    {
        return $this->manualSteps !== [];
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
