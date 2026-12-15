<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

/**
 * Everything the planner and doctor need to know about one Stripe account, read in one go.
 * Pure data — the planner and doctor never call Stripe themselves, which is what makes them
 * testable without Stripe.
 */
final readonly class StripeSnapshot
{
    /**
     * @param list<PriceFact>               $prices   active prices
     * @param list<ProductFact>             $products active products
     * @param list<PaymentMethodConfigFact> $paymentMethodConfigs
     * @param list<WebhookFact>             $webhooks
     * @param list<string>                  $failedEventTypes types of events Stripe couldn't deliver (last 24h, excluding the last 15 min)
     */
    public function __construct(
        public string $accountId,
        public bool $livemode,
        public bool $chargesEnabled,
        public bool $detailsSubmitted,
        public array $prices,
        public array $products,
        public ?PortalFact $portal,
        public array $paymentMethodConfigs,
        public array $webhooks,
        public array $failedEventTypes = [],
    ) {}

    public function priceByLookupKey(string $lookupKey): ?PriceFact
    {
        foreach ($this->prices as $p) {
            if ($p->lookupKey === $lookupKey && $p->active) {
                return $p;
            }
        }

        return null;
    }

    public function product(string $id): ?ProductFact
    {
        foreach ($this->products as $p) {
            if ($p->id === $id) {
                return $p;
            }
        }

        return null;
    }

    /** By our tag first, then by exact (case-insensitive) name. */
    public function findProduct(string $key, string $name): ?ProductFact
    {
        foreach ($this->products as $p) {
            if ($p->active && $p->doctorKey === $key) {
                return $p;
            }
        }
        foreach ($this->products as $p) {
            if ($p->active && strcasecmp(trim($p->name), trim($name)) === 0) {
                return $p;
            }
        }

        return null;
    }

    /** @return list<PriceFact> */
    public function pricesOf(string $productId): array
    {
        return array_values(array_filter($this->prices, fn (PriceFact $p) => $p->productId === $productId && $p->active));
    }

    /** @return list<WebhookFact> */
    public function webhooksAt(string $url): array
    {
        $want = rtrim($url, '/');

        return array_values(array_filter($this->webhooks, fn (WebhookFact $w) => rtrim($w->url, '/') === $want));
    }
}
