<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Tests\Support;

use Chazbit\StripeDoctor\Application\Ports\StripeAccountPort;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\Change;
use Chazbit\StripeDoctor\Domain\ValueObjects\DesiredState;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;
use RuntimeException;

/** Stripe stand-in: serves $snapshot, records applied changes, can fail one kind of change or be unreachable. */
final class FakeStripeAccount implements StripeAccountPort
{
    /** @var list<string> */
    public array $applied = [];

    /** @var class-string<Change>|null */
    public ?string $failOn = null;

    public bool $unreachable = false;

    public function __construct(public StripeSnapshot $snapshot) {}

    public function snapshot(): StripeSnapshot
    {
        if ($this->unreachable) {
            throw new RuntimeException('401 invalid API key');
        }

        return $this->snapshot;
    }

    public function apply(Change $change, DesiredState $want): string
    {
        if ($this->failOn !== null && $change instanceof $this->failOn) {
            throw new RuntimeException('Stripe said no (test)');
        }
        $this->applied[] = $change->summary();

        return $change->summary();
    }

    public function priceIdForLookupKey(string $lookupKey): ?string { return null; }

    public function customerExists(string $customerId): bool { return true; }

    public function isLive(): bool { return $this->snapshot->livemode; }
}
