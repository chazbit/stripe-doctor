<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Application\Ports;

use Chazbit\StripeDoctor\Domain\ValueObjects\CheckResult;

/**
 * An app-specific doctor check (e.g. "every Stripe customer id in our database exists in this
 * mode"). Tag implementations with 'stripe-doctor.checks' in a service provider.
 */
interface ExtraCheck
{
    /** @return list<CheckResult> */
    public function run(StripeAccountPort $stripe): array;
}
