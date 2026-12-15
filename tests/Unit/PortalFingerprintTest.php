<?php

declare(strict_types=1);

/*
| The Customer Portal as a PortalFingerprint: what you want (PortalFingerprintFns), what Stripe has
| (StripePortalMapper::fingerprint), and the request body that sets it (StripePortalMapper::requestBody).
|
| Run (from the package root):
|   ./vendor/bin/pest tests/Unit/PortalFingerprintTest.php
|
| One test at a time:
|   ./vendor/bin/pest tests/Unit/PortalFingerprintTest.php --filter="sees the dashboard built portal as matching the spec"
|   ./vendor/bin/pest tests/Unit/PortalFingerprintTest.php --filter="treats a price that does not exist yet as a difference"
|   ./vendor/bin/pest tests/Unit/PortalFingerprintTest.php --filter="notices each setting someone could flip in the dashboard"
|   ./vendor/bin/pest tests/Unit/PortalFingerprintTest.php --filter="builds a request body that reads back as the same fingerprint"
|   ./vendor/bin/pest tests/Unit/PortalFingerprintTest.php --filter="refuses a portal read without its products expanded"
*/

use Chazbit\StripeDoctor\Domain\Exceptions\StripeDoctorException;
use Chazbit\StripeDoctor\Domain\Functions\PortalFingerprintFns;
use Chazbit\StripeDoctor\Infrastructure\Mappers\StripePortalMapper;
use Chazbit\StripeDoctor\Tests\Support\Fixtures;

function spf_ids(): array
{
    return ['acme_monthly' => 'price_m', 'acme_annual' => 'price_y'];
}

it('sees the dashboard built portal as matching the spec', function () {
    $want = PortalFingerprintFns::desired(Fixtures::want()->portal, spf_ids());
    $have = StripePortalMapper::fingerprint(Fixtures::portalApiObject(['price_m', 'price_y']));

    // Trailing slash on the return url and the order Stripe lists products in don't count.
    expect($want->differencesFrom($have))->toBe([]);
});

it('treats a price that does not exist yet as a difference', function () {
    $want = PortalFingerprintFns::desired(Fixtures::want()->portal, ['acme_annual' => 'price_y']);
    $have = StripePortalMapper::fingerprint(Fixtures::portalApiObject(['price_m', 'price_y']));

    expect($want->planSwitching)->toBe('pending:acme_monthly,price_y')
        ->and($want->differencesFrom($have))->toBe(['plan_switching']);
});

it('notices each setting someone could flip in the dashboard', function () {
    $want  = PortalFingerprintFns::desired(Fixtures::want()->portal, spf_ids());
    $flips = [
        'invoice_history'       => ['features' => ['invoice_history' => ['enabled' => false]]],
        'payment_method_update' => ['features' => ['payment_method_update' => ['enabled' => false]]],
        'customer_update'       => ['features' => ['customer_update' => ['allowed_updates' => ['email', 'address', 'phone']]]],
        'cancel'                => ['features' => ['subscription_cancel' => ['mode' => 'immediately']]],
        'cancel_reason'         => ['features' => ['subscription_cancel' => ['cancellation_reason' => ['enabled' => false]]]],
        'proration'             => ['features' => ['subscription_update' => ['proration_behavior' => 'none']]],
        'privacy_policy_url'    => ['business_profile' => ['privacy_policy_url' => 'https://acme.test/old-privacy']],
        'return_url'            => ['default_return_url' => 'https://acme.test/billing'],
    ];

    foreach ($flips as $setting => $override) {
        $have = StripePortalMapper::fingerprint(Fixtures::portalApiObject(['price_m', 'price_y'], $override));
        expect($want->differencesFrom($have))->toBe([$setting]);
    }
});

it('builds a request body that reads back as the same fingerprint', function () {
    $spec = Fixtures::want()->portal;
    $body = StripePortalMapper::requestBody($spec, ['prod_m' => ['price_m'], 'prod_y' => ['price_y']]);

    // Pretend Stripe saved it and echoed it back.
    $echo = $body + ['id' => 'bpc_new', 'active' => true, 'is_default' => true];

    expect(PortalFingerprintFns::desired($spec, spf_ids())->differencesFrom(StripePortalMapper::fingerprint($echo)))->toBe([])
        ->and($body['features']['subscription_cancel']['cancellation_reason']['options'])->toContain('too_expensive');
});

it('refuses a portal read without its products expanded', function () {
    // What Stripe sends back when nobody asks for expand[]=features.subscription_update.products.
    $unexpanded = Fixtures::portalApiObject(['price_m', 'price_y']);
    unset($unexpanded['features']['subscription_update']['products']);

    expect(fn () => StripePortalMapper::fingerprint($unexpanded))->toThrow(StripeDoctorException::class, 'expand[]=features.subscription_update.products');
});
