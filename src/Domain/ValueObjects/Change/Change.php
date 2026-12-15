<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects\Change;

/**
 * One change `stripe:provision` will make to Stripe. A sum type: each variant is its own final
 * class carrying only its own data, handled with `match (true) { $c instanceof X => … }` and a
 * default that throws, so a new variant can't be silently ignored.
 */
interface Change
{
    /** One line for the dry-run diff, e.g. "Create price $10.00/month on Acme Monthly (acme_monthly)". */
    public function summary(): string;
}
