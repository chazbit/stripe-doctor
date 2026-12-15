<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Tests\Support;

use Chazbit\StripeDoctor\Application\Ports\PriceIdResolver;

/** Records which lookup keys provision asked to forget. */
final class FakePriceIdResolver implements PriceIdResolver
{
    /** @var list<string> */
    public array $forgotten = [];

    public function priceId(string $lookupKey): string { return 'price_' . $lookupKey; }

    public function forget(array $lookupKeys): void { $this->forgotten = $lookupKeys; }
}
