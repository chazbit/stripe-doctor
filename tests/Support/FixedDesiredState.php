<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Tests\Support;

use Chazbit\StripeDoctor\Application\Ports\DesiredStateSource;
use Chazbit\StripeDoctor\Domain\ValueObjects\DesiredState;

/** A DesiredStateSource that returns what it was given; null stands for "nothing defined yet". */
final class FixedDesiredState implements DesiredStateSource
{
    public function __construct(private readonly ?DesiredState $state) {}

    public function desiredState(): ?DesiredState { return $this->state; }
}
