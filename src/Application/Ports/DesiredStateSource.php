<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Application\Ports;

use Chazbit\StripeDoctor\Domain\ValueObjects\DesiredState;

/**
 * Where your app's desired Stripe setup comes from. Bind your own implementation so the state is
 * built from the config you already have (one source of truth, no second copy of your prices).
 *
 * Null means "nothing is defined yet": `stripe:doctor` still runs the checks that need no
 * definition, and `stripe:provision` refuses, because it never guesses what to create.
 */
interface DesiredStateSource
{
    public function desiredState(): ?DesiredState;
}
