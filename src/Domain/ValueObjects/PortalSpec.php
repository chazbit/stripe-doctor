<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

/**
 * The Customer Portal (Stripe's default portal configuration) as it should be.
 *
 * Plan switching refers to prices by lookup key, so the portal follows price changes made by
 * `stripe:provision` automatically.
 */
final readonly class PortalSpec
{
    /**
     * @param list<string> $switchableLookupKeys recurring prices customers may switch between (empty = no plan switching)
     * @param list<string> $customerUpdates      any of: email, address, shipping, phone, tax_id, name (empty = off)
     * @param string       $prorationBehavior    always_invoice | create_prorations | none
     */
    public function __construct(
        public string $privacyPolicyUrl,
        public string $termsOfServiceUrl,
        public string $returnUrl,
        public array $switchableLookupKeys = [],
        public bool $allowCancel = true,
        public bool $cancelAtPeriodEnd = true,
        public bool $askCancellationReason = true,
        public bool $scheduleDowngradesAtPeriodEnd = true,
        public string $prorationBehavior = 'always_invoice',
        public array $customerUpdates = ['email', 'address'],
        public bool $invoiceHistory = true,
        public bool $paymentMethodUpdate = true,
    ) {}
}
