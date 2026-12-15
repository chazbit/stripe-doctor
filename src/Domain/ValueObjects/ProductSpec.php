<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

use Chazbit\StripeDoctor\Domain\Functions\PriceLabelFns;
use InvalidArgumentException;

/**
 * One thing you sell, with the single price it should have right now.
 *
 * The lookup key is the identity: your code asks Stripe for "acme_monthly", never for a price_… id,
 * so the same code works in a sandbox and in live without copying ids between environments.
 * Change the amount here and `stripe:provision` creates the new price, moves the lookup key to it
 * and archives the old one (existing subscribers keep their old price until you migrate them).
 */
final readonly class ProductSpec
{
    /**
     * @param string      $key        stable id for this product within your app (stored as product metadata)
     * @param string      $name       product name shown on receipts, invoices and the portal
     * @param string      $lookupKey  how your code finds the price
     * @param ?string     $interval   'day' | 'week' | 'month' | 'year', or null for a one-time price
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $lookupKey,
        public int $amountCents,
        public string $currency = 'usd',
        public ?string $interval = null,
    ) {
        if ($key === '' || $name === '' || $lookupKey === '') {
            throw new InvalidArgumentException('ProductSpec needs a key, a name and a lookup key.');
        }
        if ($amountCents < 0) {
            throw new InvalidArgumentException("ProductSpec {$key}: amount can't be negative.");
        }
        if ($interval !== null && ! in_array($interval, ['day', 'week', 'month', 'year'], true)) {
            throw new InvalidArgumentException("ProductSpec {$key}: interval must be day/week/month/year or null.");
        }
    }

    public function isRecurring(): bool
    {
        return $this->interval !== null;
    }

    /** Human description of the price, e.g. "$10.00/month" or "$299.00 once". */
    public function priceLabel(): string
    {
        return PriceLabelFns::format($this->amountCents, $this->currency, $this->interval);
    }
}
