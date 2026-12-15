<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Tests\Support;

use Chazbit\StripeDoctor\Domain\ValueObjects\DesiredState;
use Chazbit\StripeDoctor\Domain\ValueObjects\DetectedWebhook;
use Chazbit\StripeDoctor\Domain\ValueObjects\PaymentMethodConfigFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\PaymentMethodsSpec;
use Chazbit\StripeDoctor\Domain\ValueObjects\PortalFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\PortalSpec;
use Chazbit\StripeDoctor\Domain\ValueObjects\PriceFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\ProductFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\ProductSpec;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;
use Chazbit\StripeDoctor\Domain\ValueObjects\WebhookFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\WebhookSpec;
use Chazbit\StripeDoctor\Infrastructure\Mappers\StripePortalMapper;
use Chazbit\StripeDoctor\Infrastructure\Support\CashierWebhookDetector;

/**
 * A realistic three-plan SaaS (monthly, yearly, lifetime) and Stripe accounts in various states,
 * so the planner and doctor tests read like the situations they guard against.
 */
final class Fixtures
{
    public const BILLING_EVENTS = ['checkout.session.completed', 'invoice.paid', 'invoice.payment_failed', 'customer.subscription.deleted', 'charge.refunded'];

    public static function want(int $monthlyCents = 1000, ?string $expectedLive = 'acct_LIVE', array $manual = ['Retries: cancel the subscription when all retries fail']): DesiredState
    {
        return new DesiredState(
            products: [
                new ProductSpec('monthly', 'Acme Monthly', 'acme_monthly', $monthlyCents, 'usd', 'month'),
                new ProductSpec('annual', 'Acme Yearly', 'acme_annual', 9900, 'usd', 'year'),
                new ProductSpec('lifetime', 'Acme Lifetime', 'acme_lifetime', 29900, 'usd', null),
            ],
            portal: new PortalSpec(
                privacyPolicyUrl: 'https://acme.test/privacy',
                termsOfServiceUrl: 'https://acme.test/terms',
                returnUrl: 'https://acme.test',
                switchableLookupKeys: ['acme_monthly', 'acme_annual'],
            ),
            paymentMethods: new PaymentMethodsSpec(['card', 'apple_pay', 'google_pay', 'link']),
            webhooks: [
                new WebhookSpec('https://acme.test/stripe/webhook/billing', self::BILLING_EVENTS, false, 'billing', null, 'STRIPE_BILLING_WEBHOOK_SECRET'),
                new WebhookSpec('https://acme.test/stripe/webhook', ['checkout.session.completed'], true, 'connect', null, 'STRIPE_WEBHOOK_SECRET'),
            ],
            manualChecks: $manual,
            expectedLiveAccount: $expectedLive,
        );
    }

    public const CASHIER_URL = 'https://acme.test/stripe/webhook';

    /** What the Cashier detector reports for an app with Cashier installed. */
    public static function cashier(string $url = self::CASHIER_URL, bool $secretConfigured = true): DetectedWebhook
    {
        return new DetectedWebhook('Cashier', $url, CashierWebhookDetector::DEFAULT_EVENTS, 'php artisan cashier:webhook', 'STRIPE_WEBHOOK_SECRET', $secretConfigured);
    }

    /** A brand-new Stripe account: nothing set up. */
    public static function empty(bool $live = false): StripeSnapshot
    {
        return new StripeSnapshot('acct_SANDBOX', $live, true, true, [], [], null, [], [], []);
    }

    /**
     * A first setup done by hand in the dashboard: right products/prices without lookup keys, the
     * portal set up correctly, payment methods trimmed, both webhooks created in the dashboard.
     */
    public static function handBuilt(bool $tagged = false, ?array $priceOverrides = null): StripeSnapshot
    {
        $prices = $priceOverrides ?? [
            new PriceFact('price_m', 'prod_m', $tagged ? 'acme_monthly' : null, true, 1000, 'usd', 'month'),
            new PriceFact('price_y', 'prod_y', $tagged ? 'acme_annual' : null, true, 9900, 'usd', 'year'),
            new PriceFact('price_l', 'prod_l', $tagged ? 'acme_lifetime' : null, true, 29900, 'usd', null),
        ];

        return new StripeSnapshot(
            accountId: 'acct_LIVE',
            livemode: true,
            chargesEnabled: true,
            detailsSubmitted: true,
            prices: $prices,
            products: [
                new ProductFact('prod_m', 'Acme Monthly', true, $tagged ? 'monthly' : null),
                new ProductFact('prod_y', 'Acme Yearly', true, $tagged ? 'annual' : null),
                new ProductFact('prod_l', 'Acme Lifetime', true, $tagged ? 'lifetime' : null),
                new ProductFact('prod_old', 'Acme Monthly Plan', true, null),
            ],
            portal: new PortalFact('bpc_1', StripePortalMapper::fingerprint(self::portalApiObject(['price_m', 'price_y']))),
            paymentMethodConfigs: [
                self::pmc('pmc_default', 'Default', true, false, ['card', 'apple_pay', 'google_pay', 'link']),
                self::pmc('pmc_billing', 'Billing Payments', false, false, ['card', 'apple_pay', 'google_pay', 'link']),
                self::pmc('pmc_plaid', 'Default', false, true, ['card', 'klarna', 'us_bank_account']),
            ],
            webhooks: [
                new WebhookFact('we_billing', 'https://acme.test/stripe/webhook/billing', self::BILLING_EVENTS, true),
                new WebhookFact('we_connect', 'https://acme.test/stripe/webhook', ['checkout.session.completed'], true),
            ],
        );
    }

    /** @param list<string> $on */
    public static function pmc(string $id, string $name, bool $default, bool $platform, array $on, array $preferenceOnly = [], array $locked = []): PaymentMethodConfigFact
    {
        $all  = ['card', 'apple_pay', 'google_pay', 'link', 'klarna', 'affirm', 'us_bank_account', 'cashapp', 'amazon_pay'];
        $pref = $eff = [];
        foreach ($all as $m) {
            $eff[$m]  = in_array($m, $on, true);
            $pref[$m] = in_array($m, $on, true) || in_array($m, $preferenceOnly, true);
        }

        return new PaymentMethodConfigFact($id, $name, $default, $platform, $pref, $eff, $locked);
    }

    /** A billing_portal.configuration as Stripe returns it (array form), set up by hand. */
    public static function portalApiObject(array $priceIds, array $overrides = []): array
    {
        $object = [
            'id'       => 'bpc_1',
            'object'   => 'billing_portal.configuration',
            'active'   => true,
            'is_default' => true,
            'business_profile' => ['headline' => null, 'privacy_policy_url' => 'https://acme.test/privacy', 'terms_of_service_url' => 'https://acme.test/terms'],
            'default_return_url' => 'https://acme.test/',
            'features' => [
                'customer_update'       => ['enabled' => true, 'allowed_updates' => ['email', 'address']],
                'invoice_history'       => ['enabled' => true],
                'payment_method_update' => ['enabled' => true, 'payment_method_configuration' => 'pmc_billing'],
                'subscription_cancel'   => [
                    'enabled' => true, 'mode' => 'at_period_end', 'proration_behavior' => 'none',
                    'cancellation_reason' => ['enabled' => true, 'options' => ['too_expensive', 'other']],
                ],
                'subscription_update'   => [
                    'enabled' => true,
                    'default_allowed_updates' => ['price'],
                    'products' => [
                        ['product' => 'prod_y', 'prices' => [$priceIds[1] ?? 'price_y']],
                        ['product' => 'prod_m', 'prices' => [$priceIds[0] ?? 'price_m']],
                    ],
                    'proration_behavior' => 'always_invoice',
                    'schedule_at_period_end' => ['conditions' => [['type' => 'shortening_interval'], ['type' => 'decreasing_item_amount']]],
                ],
            ],
        ];

        return array_replace_recursive($object, $overrides);
    }
}
