<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

use InvalidArgumentException;

/**
 * Everything your app needs Stripe to look like. One instance describes both the sandbox and
 * live — that's the point: the same definition is applied to both, so they can't drift.
 */
final readonly class DesiredState
{
    /**
     * @param list<ProductSpec> $products
     * @param list<WebhookSpec> $webhooks
     * @param list<string>      $manualChecks things the Stripe API can't read; printed by the doctor as a checklist
     * @param ?string           $expectedLiveAccount acct_… your live key must belong to (catches "right key, wrong account")
     */
    public function __construct(
        public array $products,
        public ?PortalSpec $portal = null,
        public ?PaymentMethodsSpec $paymentMethods = null,
        public array $webhooks = [],
        public array $manualChecks = [],
        public ?string $expectedLiveAccount = null,
    ) {
        $seen = [];
        foreach ($products as $p) {
            if (isset($seen[$p->lookupKey])) {
                throw new InvalidArgumentException("Lookup key {$p->lookupKey} is used twice.");
            }
            $seen[$p->lookupKey] = true;
        }
        if ($portal !== null) {
            foreach ($portal->switchableLookupKeys as $key) {
                $product = $this->productByLookupKey($key);
                if ($product === null || ! $product->isRecurring()) {
                    throw new InvalidArgumentException("Portal plan switching lists {$key}, which isn't a recurring product here.");
                }
            }
        }
    }

    public function productByLookupKey(string $lookupKey): ?ProductSpec
    {
        foreach ($this->products as $p) {
            if ($p->lookupKey === $lookupKey) {
                return $p;
            }
        }

        return null;
    }
}
