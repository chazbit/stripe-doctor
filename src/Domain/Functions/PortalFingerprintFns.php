<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\Functions;

use Chazbit\StripeDoctor\Domain\ValueObjects\PortalFingerprint;
use Chazbit\StripeDoctor\Domain\ValueObjects\PortalSpec;

/**
 * What the Customer Portal should look like, as a PortalFingerprint. Pure.
 * (What Stripe actually has is read by Infrastructure\Mappers\StripePortalMapper.)
 */
final class PortalFingerprintFns
{
    /**
     * @param array<string,string> $priceIdsByLookupKey resolved ids; a key without one fingerprints
     *                                                   as "pending:<key>", so it never matches Stripe
     */
    public static function desired(PortalSpec $spec, array $priceIdsByLookupKey): PortalFingerprint
    {
        $switchIds = [];
        foreach ($spec->switchableLookupKeys as $key) {
            $switchIds[] = $priceIdsByLookupKey[$key] ?? "pending:{$key}";
        }
        sort($switchIds);
        $switching = $switchIds !== [];

        $customerUpdates = $spec->customerUpdates;
        sort($customerUpdates);

        return new PortalFingerprint(
            invoiceHistory:      $spec->invoiceHistory ? 'on' : 'off',
            paymentMethodUpdate: $spec->paymentMethodUpdate ? 'on' : 'off',
            customerUpdate:      $customerUpdates === [] ? 'off' : implode(',', $customerUpdates),
            cancel:              $spec->allowCancel ? ($spec->cancelAtPeriodEnd ? 'at_period_end' : 'immediately') : 'off',
            cancelReason:        $spec->allowCancel && $spec->askCancellationReason ? 'on' : 'off',
            planSwitching:       $switching ? implode(',', $switchIds) : 'off',
            proration:           $switching ? $spec->prorationBehavior : '-',
            scheduleAtPeriodEnd: $switching ? ($spec->scheduleDowngradesAtPeriodEnd ? 'decreasing_item_amount,shortening_interval' : 'none') : '-',
            privacyPolicyUrl:    PortalFingerprint::url($spec->privacyPolicyUrl),
            termsOfServiceUrl:   PortalFingerprint::url($spec->termsOfServiceUrl),
            returnUrl:           PortalFingerprint::url($spec->returnUrl),
        );
    }
}
