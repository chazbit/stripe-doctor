<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Application\Ports;

use Chazbit\StripeDoctor\Domain\ValueObjects\Change\Change;
use Chazbit\StripeDoctor\Domain\ValueObjects\DesiredState;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;

/**
 * Everything this package does to or asks of Stripe. The only class that talks to Stripe
 * implements this; the planner and doctor are pure and never see it.
 */
interface StripeAccountPort
{
    /** Read the account in one go (prices, products, portal, payment methods, webhooks, failed deliveries). */
    public function snapshot(): StripeSnapshot;

    /**
     * Make one change. Returns a line for the log — for a created webhook it includes the signing
     * secret, which Stripe only ever shows once.
     */
    public function apply(Change $change, DesiredState $want): string;

    /** Active price id for a lookup key, or null. */
    public function priceIdForLookupKey(string $lookupKey): ?string;

    /** Does this customer exist (and isn't deleted) in the key's mode? False for a test-mode id under a live key. */
    public function customerExists(string $customerId): bool;

    public function isLive(): bool;
}
