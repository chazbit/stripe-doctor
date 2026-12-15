<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

/**
 * Which payment methods your own payment method configurations offer. Everything not listed is
 * turned off. Configurations a platform manages for you (e.g. one created by Plaid) are left alone.
 *
 * Names are Stripe's API names: card, apple_pay, google_pay, link, us_bank_account, klarna, …
 */
final readonly class PaymentMethodsSpec
{
    /** @param list<string> $on */
    public function __construct(
        public array $on = ['card', 'apple_pay', 'google_pay', 'link'],
    ) {}

    public function wantsOn(string $method): bool
    {
        return in_array($method, $this->on, true);
    }
}
