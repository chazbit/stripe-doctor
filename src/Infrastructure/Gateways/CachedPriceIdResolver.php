<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Infrastructure\Gateways;

use Chazbit\StripeDoctor\Application\Ports\PriceIdResolver;
use Chazbit\StripeDoctor\Application\Ports\StripeAccountPort;
use Chazbit\StripeDoctor\Domain\Exceptions\StripeDoctorException;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * PriceIdResolver over the Laravel cache. The cache key includes the key's mode, so test and live
 * answers never mix. A missing price is never cached — provision may fix it any second.
 */
final class CachedPriceIdResolver implements PriceIdResolver
{
    public function __construct(
        private readonly StripeAccountPort $stripe,
        private readonly Cache $cache,
        private readonly int $ttlSeconds = 600,
    ) {}

    public function priceId(string $lookupKey): string
    {
        $id = (string) $this->cache->remember(
            $this->cacheKey($lookupKey),
            $this->ttlSeconds,
            fn () => $this->stripe->priceIdForLookupKey($lookupKey) ?? '',
        );

        if ($id === '') {
            $this->forget([$lookupKey]);
            throw StripeDoctorException::noPriceForLookupKey($lookupKey);
        }

        return $id;
    }

    public function forget(array $lookupKeys): void
    {
        foreach ($lookupKeys as $key) {
            $this->cache->forget($this->cacheKey($key));
        }
    }

    private function cacheKey(string $lookupKey): string
    {
        return 'stripe-doctor:price:' . ($this->stripe->isLive() ? 'live' : 'test') . ':' . $lookupKey;
    }
}
