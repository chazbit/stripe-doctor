<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Infrastructure\Mappers;

use Chazbit\StripeDoctor\Domain\Exceptions\StripeDoctorException;
use Chazbit\StripeDoctor\Domain\ValueObjects\PortalFingerprint;
use Chazbit\StripeDoctor\Domain\ValueObjects\PortalSpec;

/**
 * Stripe's billing_portal.configuration ⇄ the domain. Reads Stripe's object into a
 * PortalFingerprint, and turns a PortalSpec into the create/update request body. No API calls.
 */
final class StripePortalMapper
{
    /** Every cancellation reason Stripe offers; the survey shows all of them. */
    private const CANCELLATION_REASONS = [
        'too_expensive', 'missing_features', 'switched_service', 'unused',
        'customer_service', 'too_complex', 'low_quality', 'other',
    ];

    /**
     * @param array<string,mixed> $config a billing_portal.configuration object, as an array, retrieved
     *                                    with expand[]=features.subscription_update.products
     * @throws StripeDoctorException when plan switching is on but the products weren't expanded
     */
    public static function fingerprint(array $config): PortalFingerprint
    {
        $f = (array) ($config['features'] ?? []);

        $update = (array) ($f['subscription_update'] ?? []);
        if ((bool) ($update['enabled'] ?? false) && ! array_key_exists('products', $update)) {
            throw new StripeDoctorException(
                'Stripe returned the Customer Portal without its plan-switching products — read it with '
                . 'expand[]=features.subscription_update.products, or plan switching looks off when it isn\'t.'
            );
        }

        $cu      = (array) ($f['customer_update'] ?? []);
        $allowed = array_values(array_map('strval', (array) ($cu['allowed_updates'] ?? [])));
        sort($allowed);

        $sc       = (array) ($f['subscription_cancel'] ?? []);
        $cancelOn = (bool) ($sc['enabled'] ?? false);

        $su       = (array) ($f['subscription_update'] ?? []);
        $priceIds = [];
        foreach ((array) ($su['products'] ?? []) as $product) {
            foreach ((array) (((array) $product)['prices'] ?? []) as $price) {
                $priceIds[] = (string) $price;
            }
        }
        sort($priceIds);
        $switching = (bool) ($su['enabled'] ?? false) && $priceIds !== [];

        $conditions = [];
        foreach ((array) (((array) ($su['schedule_at_period_end'] ?? []))['conditions'] ?? []) as $c) {
            $conditions[] = (string) (((array) $c)['type'] ?? '');
        }
        sort($conditions);

        $bp = (array) ($config['business_profile'] ?? []);

        return new PortalFingerprint(
            invoiceHistory:      (bool) (((array) ($f['invoice_history'] ?? []))['enabled'] ?? false) ? 'on' : 'off',
            paymentMethodUpdate: (bool) (((array) ($f['payment_method_update'] ?? []))['enabled'] ?? false) ? 'on' : 'off',
            customerUpdate:      (bool) ($cu['enabled'] ?? false) && $allowed !== [] ? implode(',', $allowed) : 'off',
            cancel:              $cancelOn ? (string) ($sc['mode'] ?? 'at_period_end') : 'off',
            cancelReason:        $cancelOn && (bool) (((array) ($sc['cancellation_reason'] ?? []))['enabled'] ?? false) ? 'on' : 'off',
            planSwitching:       $switching ? implode(',', $priceIds) : 'off',
            proration:           $switching ? (string) ($su['proration_behavior'] ?? '') : '-',
            scheduleAtPeriodEnd: $switching ? ($conditions === [] ? 'none' : implode(',', $conditions)) : '-',
            privacyPolicyUrl:    PortalFingerprint::url((string) ($bp['privacy_policy_url'] ?? '')),
            termsOfServiceUrl:   PortalFingerprint::url((string) ($bp['terms_of_service_url'] ?? '')),
            returnUrl:           PortalFingerprint::url((string) ($config['default_return_url'] ?? '')),
        );
    }

    /**
     * Request body for POST /v1/billing_portal/configurations[/{id}].
     *
     * @param array<string,list<string>> $priceIdsByProduct product id → price ids customers may switch between
     * @return array<string,mixed>
     */
    public static function requestBody(PortalSpec $spec, array $priceIdsByProduct): array
    {
        $features = [
            'invoice_history'       => ['enabled' => $spec->invoiceHistory],
            'payment_method_update' => ['enabled' => $spec->paymentMethodUpdate],
            'customer_update'       => $spec->customerUpdates === []
                ? ['enabled' => false]
                : ['enabled' => true, 'allowed_updates' => array_values($spec->customerUpdates)],
            'subscription_cancel'   => ! $spec->allowCancel ? ['enabled' => false] : [
                'enabled'             => true,
                'mode'                => $spec->cancelAtPeriodEnd ? 'at_period_end' : 'immediately',
                'cancellation_reason' => ['enabled' => $spec->askCancellationReason, 'options' => self::CANCELLATION_REASONS],
            ],
            'subscription_update'   => ['enabled' => false],
        ];

        if ($priceIdsByProduct !== []) {
            $products = [];
            foreach ($priceIdsByProduct as $productId => $priceIds) {
                $products[] = ['product' => $productId, 'prices' => array_values($priceIds)];
            }
            $features['subscription_update'] = [
                'enabled'                 => true,
                'default_allowed_updates' => ['price'],
                'products'                => $products,
                'proration_behavior'      => $spec->prorationBehavior,
                'schedule_at_period_end'  => [
                    'conditions' => $spec->scheduleDowngradesAtPeriodEnd
                        ? [['type' => 'decreasing_item_amount'], ['type' => 'shortening_interval']]
                        : '',
                ],
            ];
        }

        return [
            'business_profile'   => [
                'privacy_policy_url'   => $spec->privacyPolicyUrl,
                'terms_of_service_url' => $spec->termsOfServiceUrl,
            ],
            'default_return_url' => $spec->returnUrl,
            'features'           => $features,
        ];
    }
}
