<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Application\Ports;

use Chazbit\StripeDoctor\Domain\Exceptions\StripeDoctorException;

/**
 * lookup key → the active Stripe price id, for checkout. The same key works in a sandbox and in
 * live, so no price id ever lives in .env. Implementations may cache; `stripe:provision` calls
 * forget() after it changes prices.
 */
interface PriceIdResolver
{
    /** @throws StripeDoctorException when no active price carries the key */
    public function priceId(string $lookupKey): string;

    /** @param list<string> $lookupKeys */
    public function forget(array $lookupKeys): void;
}
