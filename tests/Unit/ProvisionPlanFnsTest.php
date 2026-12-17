<?php

declare(strict_types=1);

/*
| ProvisionPlanFns — desired state + what Stripe has → the changes. Pure; no Stripe, no Laravel.
|
| Run (from the package root):
|   ./vendor/bin/pest tests/Unit/ProvisionPlanFnsTest.php
|
| One test at a time:
|   ./vendor/bin/pest tests/Unit/ProvisionPlanFnsTest.php --filter="sets up a brand new account from nothing"
|   ./vendor/bin/pest tests/Unit/ProvisionPlanFnsTest.php --filter="asks a person for the first portal save instead of planning it"
|   ./vendor/bin/pest tests/Unit/ProvisionPlanFnsTest.php --filter="asks for nothing once a default portal exists or no portal is wanted"
|   ./vendor/bin/pest tests/Unit/ProvisionPlanFnsTest.php --filter="adopts a hand built account without duplicating anything"
|   ./vendor/bin/pest tests/Unit/ProvisionPlanFnsTest.php --filter="plans nothing the second time"
|   ./vendor/bin/pest tests/Unit/ProvisionPlanFnsTest.php --filter="replaces a price when the amount changes and points the portal at it"
|   ./vendor/bin/pest tests/Unit/ProvisionPlanFnsTest.php --filter="renames a product whose name drifted"
|   ./vendor/bin/pest tests/Unit/ProvisionPlanFnsTest.php --filter="creates a price on an existing product when none matches"
|   ./vendor/bin/pest tests/Unit/ProvisionPlanFnsTest.php --filter="turns off extra payment methods but leaves platform configs alone"
|   ./vendor/bin/pest tests/Unit/ProvisionPlanFnsTest.php --filter="does not fight Stripe over a method it has not made available"
|   ./vendor/bin/pest tests/Unit/ProvisionPlanFnsTest.php --filter="adds missing webhook events and re-enables a disabled endpoint"
|   ./vendor/bin/pest tests/Unit/ProvisionPlanFnsTest.php --filter="fixes a portal setting someone changed"
*/

use Chazbit\StripeDoctor\Domain\Functions\ProvisionPlanFns;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\AdoptPrice;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\CreatePrice;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\CreateProduct;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\CreateWebhook;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\RenameProduct;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\SetPaymentMethods;
use Chazbit\StripeDoctor\Domain\ValueObjects\DesiredState;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\UpdatePortal;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\UpdateWebhook;
use Chazbit\StripeDoctor\Domain\ValueObjects\PortalFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\PriceFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\ProductFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;
use Chazbit\StripeDoctor\Domain\ValueObjects\WebhookFact;
use Chazbit\StripeDoctor\Infrastructure\Mappers\StripePortalMapper;
use Chazbit\StripeDoctor\Tests\Support\Fixtures;

/** @return list<string> short class names, in order */
function sp_kinds(array $plan): array
{
    return array_map(fn ($c) => (new ReflectionClass($c))->getShortName(), $plan);
}

function sp_with(StripeSnapshot $s, array $changes): StripeSnapshot
{
    $args = [
        'accountId' => $s->accountId, 'livemode' => $s->livemode, 'chargesEnabled' => $s->chargesEnabled,
        'detailsSubmitted' => $s->detailsSubmitted, 'prices' => $s->prices, 'products' => $s->products,
        'portal' => $s->portal, 'paymentMethodConfigs' => $s->paymentMethodConfigs, 'webhooks' => $s->webhooks,
        'failedEventTypes' => $s->failedEventTypes,
    ];

    return new StripeSnapshot(...array_replace($args, $changes));
}

it('sets up a brand new account from nothing', function () {
    $plan = ProvisionPlanFns::plan(Fixtures::want(), Fixtures::empty());

    // No portal change: the API can't create the first default portal, so that is a manual step.
    expect(sp_kinds($plan))->toBe(['CreateProduct', 'CreateProduct', 'CreateProduct', 'CreateWebhook', 'CreateWebhook'])
        ->and($plan[0]->spec->lookupKey)->toBe('acme_monthly')
        ->and($plan[4]->spec->connect)->toBeTrue();
});

it('asks a person for the first portal save instead of planning it', function () {
    expect(ProvisionPlanFns::manualSteps(Fixtures::want(), Fixtures::empty()))->toBe([
        'Customer Portal: open Settings → Billing → Customer portal in the Stripe Dashboard and click "Save changes" once (Stripe\'s API can\'t create the first default portal), then run stripe:provision again to apply your portal settings.',
    ]);
});

it('asks for nothing once a default portal exists or no portal is wanted', function () {
    $noPortalWanted = new DesiredState(products: Fixtures::want()->products);

    expect(ProvisionPlanFns::manualSteps(Fixtures::want(), Fixtures::handBuilt()))->toBe([])
        ->and(ProvisionPlanFns::manualSteps($noPortalWanted, Fixtures::empty()))->toBe([]);
});

it('adopts a hand built account without duplicating anything', function () {
    // Products and prices made in the dashboard, no lookup keys yet. Portal, methods and webhooks already right.
    $plan = ProvisionPlanFns::plan(Fixtures::want(), Fixtures::handBuilt());

    expect(sp_kinds($plan))->toBe(['AdoptPrice', 'AdoptPrice', 'AdoptPrice'])
        ->and(array_map(fn (AdoptPrice $a) => $a->priceId, $plan))->toBe(['price_m', 'price_y', 'price_l']);
});

it('plans nothing the second time', function () {
    expect(ProvisionPlanFns::plan(Fixtures::want(), Fixtures::handBuilt(tagged: true)))->toBe([]);
});

it('replaces a price when the amount changes and points the portal at it', function () {
    $plan = ProvisionPlanFns::plan(Fixtures::want(monthlyCents: 1200), Fixtures::handBuilt(tagged: true));

    expect(sp_kinds($plan))->toBe(['CreatePrice', 'UpdatePortal'])
        ->and($plan[0]->replacesPriceId)->toBe('price_m')
        ->and($plan[0]->spec->amountCents)->toBe(1200)
        ->and($plan[1]->differences)->toContain('plan_switching');
});

it('renames a product whose name drifted', function () {
    $s = sp_with(Fixtures::handBuilt(tagged: true), ['products' => [
        new ProductFact('prod_m', 'Acme Monthly Plan v2', true, 'monthly'),
        new ProductFact('prod_y', 'Acme Yearly', true, 'annual'),
        new ProductFact('prod_l', 'Acme Lifetime', true, 'lifetime'),
    ]]);
    $plan = ProvisionPlanFns::plan(Fixtures::want(), $s);

    expect(sp_kinds($plan))->toBe(['RenameProduct'])
        ->and($plan[0]->to)->toBe('Acme Monthly');
});

it('creates a price on an existing product when none matches', function () {
    // The yearly product exists, but its only price is $89 — don't touch it, add $99 and key it.
    $s = sp_with(Fixtures::handBuilt(), ['prices' => [
        new PriceFact('price_m', 'prod_m', null, true, 1000, 'usd', 'month'),
        new PriceFact('price_y_old', 'prod_y', null, true, 8900, 'usd', 'year'),
        new PriceFact('price_l', 'prod_l', null, true, 29900, 'usd', null),
    ]]);
    $plan = ProvisionPlanFns::plan(Fixtures::want(), $s);

    expect(sp_kinds($plan))->toContain('CreatePrice');
    $create = array_values(array_filter($plan, fn ($c) => $c instanceof CreatePrice))[0];
    expect($create->productId)->toBe('prod_y')
        ->and($create->replacesPriceId)->toBeNull();
});

it('turns off extra payment methods but leaves platform configs alone', function () {
    $s = sp_with(Fixtures::handBuilt(tagged: true), ['paymentMethodConfigs' => [
        Fixtures::pmc('pmc_default', 'Default', true, false, ['card', 'apple_pay', 'google_pay', 'link', 'us_bank_account', 'klarna']),
        Fixtures::pmc('pmc_billing', 'Billing Payments', false, false, ['card', 'apple_pay', 'link', 'cashapp']),
        Fixtures::pmc('pmc_plaid', 'Default', false, true, ['klarna']),
    ]]);
    $plan = ProvisionPlanFns::plan(Fixtures::want(), $s);

    expect(sp_kinds($plan))->toBe(['SetPaymentMethods', 'SetPaymentMethods'])
        ->and($plan[0]->set)->toBe(['klarna' => false, 'us_bank_account' => false])
        ->and($plan[1]->set)->toBe(['cashapp' => false, 'google_pay' => true]);
});

it('does not fight Stripe over a method it has not made available', function () {
    // Preference is already "on" for apple_pay, Stripe just isn't showing it yet. Nothing to plan.
    $s = sp_with(Fixtures::handBuilt(tagged: true), ['paymentMethodConfigs' => [
        Fixtures::pmc('pmc_default', 'Default', true, false, ['card', 'google_pay', 'link'], preferenceOnly: ['apple_pay']),
    ]]);

    expect(ProvisionPlanFns::plan(Fixtures::want(), $s))->toBe([]);
});

it('adds missing webhook events and re-enables a disabled endpoint', function () {
    $s = sp_with(Fixtures::handBuilt(tagged: true), ['webhooks' => [
        new WebhookFact('we_billing', 'https://acme.test/stripe/webhook/billing/', ['checkout.session.completed', 'invoice.paid'], false),
        new WebhookFact('we_connect', 'https://acme.test/stripe/webhook', ['*'], true),
    ]]);
    $plan = ProvisionPlanFns::plan(Fixtures::want(), $s);

    expect(sp_kinds($plan))->toBe(['UpdateWebhook'])
        ->and($plan[0]->enable)->toBeTrue()
        ->and($plan[0]->missingEvents)->toBe(['invoice.payment_failed', 'customer.subscription.deleted', 'charge.refunded']);
});

it('fixes a portal setting someone changed', function () {
    $changed = Fixtures::portalApiObject(['price_m', 'price_y'], ['features' => ['subscription_cancel' => ['mode' => 'immediately']]]);
    $s = sp_with(Fixtures::handBuilt(tagged: true), ['portal' => new PortalFact('bpc_1', StripePortalMapper::fingerprint($changed))]);
    $plan = ProvisionPlanFns::plan(Fixtures::want(), $s);

    expect(sp_kinds($plan))->toBe(['UpdatePortal'])
        ->and($plan[0]->differences)->toBe(['cancel']);
});
