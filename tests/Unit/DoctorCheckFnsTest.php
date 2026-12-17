<?php

declare(strict_types=1);

/*
| DoctorCheckFns — is this environment's Stripe wired the way the app needs? Pure; no Stripe, no Laravel.
|
| Run (from the package root):
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php
|
| One test at a time:
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="gives a provisioned live account a clean bill of health"
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="fails production running on a test key"
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="fails a live key from the wrong account"
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="warns about a live key outside production"
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="fails missing lookup keys before provisioning"
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="fails a price that charges the wrong amount"
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="fails when cards are off or extra methods are on"
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="fails a missing or disabled webhook and warns about duplicates"
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="fails when Stripe could not deliver events"
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="lists the manual checks and the webhook source question"
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="checks a detected webhook the definition does not list"
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="leaves a detected webhook to the definition when it lists that url"
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="lists an endpoint the definition does not mention"
|   ./vendor/bin/pest tests/Unit/DoctorCheckFnsTest.php --filter="says how to get the first default portal when there is none"
*/

use Chazbit\StripeDoctor\Domain\Functions\DoctorCheckFns;
use Chazbit\StripeDoctor\Domain\ValueObjects\CheckResult;
use Chazbit\StripeDoctor\Domain\ValueObjects\CheckStatus;
use Chazbit\StripeDoctor\Domain\ValueObjects\PriceFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;
use Chazbit\StripeDoctor\Domain\ValueObjects\WebhookFact;
use Chazbit\StripeDoctor\Tests\Support\Fixtures;

/** @return list<string> "STATUS area: message" for every result with that status */
function spd_lines(array $results, CheckStatus $status): array
{
    return array_values(array_map(
        fn (CheckResult $r) => "{$r->area}: {$r->message}",
        array_filter($results, fn (CheckResult $r) => $r->status === $status),
    ));
}

function spd_snapshot(StripeSnapshot $s, array $changes): StripeSnapshot
{
    $args = [
        'accountId' => $s->accountId, 'livemode' => $s->livemode, 'chargesEnabled' => $s->chargesEnabled,
        'detailsSubmitted' => $s->detailsSubmitted, 'prices' => $s->prices, 'products' => $s->products,
        'portal' => $s->portal, 'paymentMethodConfigs' => $s->paymentMethodConfigs, 'webhooks' => $s->webhooks,
        'failedEventTypes' => $s->failedEventTypes,
    ];

    return new StripeSnapshot(...array_replace($args, $changes));
}

/** Tagged live account with both endpoints tagged with their source, so nothing needs a manual look. */
function spd_healthy(): StripeSnapshot
{
    return spd_snapshot(Fixtures::handBuilt(tagged: true), ['webhooks' => [
        new WebhookFact('we_billing', 'https://acme.test/stripe/webhook/billing', Fixtures::BILLING_EVENTS, true, 'account'),
        new WebhookFact('we_connect', 'https://acme.test/stripe/webhook', ['checkout.session.completed'], true, 'connect'),
    ]]);
}

it('gives a provisioned live account a clean bill of health', function () {
    $results = DoctorCheckFns::run(Fixtures::want(manual: []), spd_healthy(), appIsProduction: true);

    expect(spd_lines($results, CheckStatus::FAIL))->toBe([])
        ->and(spd_lines($results, CheckStatus::WARN))->toBe([])
        ->and(spd_lines($results, CheckStatus::MANUAL))->toBe([])
        ->and(DoctorCheckFns::hasFailures($results))->toBeFalse();
});

it('fails production running on a test key', function () {
    $results = DoctorCheckFns::run(Fixtures::want(), spd_snapshot(spd_healthy(), ['livemode' => false]), appIsProduction: true);

    expect(spd_lines($results, CheckStatus::FAIL)[0])->toStartWith('Keys: Production is using a TEST key');
});

it('fails a live key from the wrong account', function () {
    $results = DoctorCheckFns::run(Fixtures::want(), spd_snapshot(spd_healthy(), ['accountId' => 'acct_SOMEONE_ELSE']), appIsProduction: true);

    expect(spd_lines($results, CheckStatus::FAIL))->toBe(['Account: Live key belongs to acct_SOMEONE_ELSE, expected acct_LIVE.']);
});

it('warns about a live key outside production', function () {
    $results = DoctorCheckFns::run(Fixtures::want(manual: []), spd_healthy(), appIsProduction: false);

    expect(spd_lines($results, CheckStatus::WARN))->toBe(['Keys: A LIVE key outside production — real cards get charged from here.'])
        ->and(DoctorCheckFns::hasFailures($results))->toBeFalse();
});

it('fails missing lookup keys before provisioning', function () {
    // The hand-built account: everything charges the right amount, but nothing has a lookup key yet.
    $fails = spd_lines(DoctorCheckFns::run(Fixtures::want(), Fixtures::handBuilt(), appIsProduction: true), CheckStatus::FAIL);

    expect($fails)->toContain('Prices: No active price with lookup key acme_monthly — run stripe:provision.')
        ->and($fails)->toContain('Prices: No active price with lookup key acme_lifetime — run stripe:provision.');
});

it('fails a price that charges the wrong amount', function () {
    $s = spd_snapshot(spd_healthy(), ['prices' => [
        new PriceFact('price_m', 'prod_m', 'acme_monthly', true, 900, 'usd', 'month'),
        new PriceFact('price_y', 'prod_y', 'acme_annual', true, 9900, 'usd', 'year'),
        new PriceFact('price_l', 'prod_l', 'acme_lifetime', true, 29900, 'usd', null),
    ]]);

    expect(spd_lines(DoctorCheckFns::run(Fixtures::want(), $s, true), CheckStatus::FAIL))
        ->toBe(['Prices: acme_monthly charges $9.00/month, should be $10.00/month — run stripe:provision.']);
});

it('fails when cards are off or extra methods are on', function () {
    $s = spd_snapshot(spd_healthy(), ['paymentMethodConfigs' => [
        Fixtures::pmc('pmc_default', 'Default', true, false, ['apple_pay', 'google_pay', 'link']),
        Fixtures::pmc('pmc_billing', 'Billing Payments', false, false, ['card', 'apple_pay', 'google_pay', 'link', 'cashapp']),
        Fixtures::pmc('pmc_plaid', 'Default', false, true, ['klarna']),
    ]]);

    expect(spd_lines(DoctorCheckFns::run(Fixtures::want(), $s, true), CheckStatus::FAIL))->toBe([
        'Payment methods: "Default" has cards OFF — nobody can pay.',
        'Payment methods: "Billing Payments" also offers cashapp — run stripe:provision.',
    ]);
});

it('fails a missing or disabled webhook and warns about duplicates', function () {
    $s = spd_snapshot(spd_healthy(), ['webhooks' => [
        new WebhookFact('we_1', 'https://acme.test/stripe/webhook/billing', Fixtures::BILLING_EVENTS, false, 'account'),
        new WebhookFact('we_2', 'https://acme.test/stripe/webhook/billing/', Fixtures::BILLING_EVENTS, true, 'account'),
    ]]);
    $results = DoctorCheckFns::run(Fixtures::want(), $s, true);

    expect(spd_lines($results, CheckStatus::FAIL))->toBe([
        'Webhooks: https://acme.test/stripe/webhook/billing is disabled.',
        "Webhooks: No endpoint at https://acme.test/stripe/webhook — Stripe can't tell the app anything. Run stripe:provision.",
    ])->and(spd_lines($results, CheckStatus::WARN))->toBe([
        'Webhooks: 2 endpoints point at https://acme.test/stripe/webhook/billing — every event arrives more than once.',
    ]);
});

it('fails when Stripe could not deliver events', function () {
    $s = spd_snapshot(spd_healthy(), ['failedEventTypes' => ['invoice.paid', 'checkout.session.completed', 'invoice.paid']]);
    $fails = spd_lines(DoctorCheckFns::run(Fixtures::want(), $s, true), CheckStatus::FAIL);

    expect($fails)->not->toBeEmpty()
        ->and($fails[0])->toStartWith("Deliveries: 3 event(s) Stripe couldn't deliver in the last 24 hours (invoice.paid ×2, checkout.session.completed ×1).");
});

it('lists the manual checks and the webhook source question', function () {
    // Endpoints made in the dashboard carry no tag, and Stripe's API never says which source they listen to.
    $manual = spd_lines(DoctorCheckFns::run(Fixtures::want(), Fixtures::handBuilt(tagged: true), true), CheckStatus::MANUAL);

    expect($manual)->toBe([
        "Webhooks: Confirm https://acme.test/stripe/webhook/billing listens to events from your account (Developers → Webhooks; Stripe's API doesn't say).",
        "Webhooks: Confirm https://acme.test/stripe/webhook listens to events from connected accounts (Developers → Webhooks; Stripe's API doesn't say).",
        'Dashboard: Retries: cancel the subscription when all retries fail',
    ]);
});

it('checks a detected webhook the definition does not list', function () {
    $cashier = Fixtures::cashier('https://acme.test/cashier/webhook');
    $results = DoctorCheckFns::run(Fixtures::want(manual: []), spd_healthy(), appIsProduction: true, detected: [$cashier]);

    expect(spd_lines($results, CheckStatus::FAIL))->toBe([
        'Webhooks: Cashier listens at https://acme.test/cashier/webhook, but Stripe has no endpoint there, so Cashier never hears about payments or cancellations. Run: php artisan cashier:webhook',
    ]);
});

it('leaves a detected webhook to the definition when it lists that url', function () {
    // Fixtures::want() already declares https://acme.test/stripe/webhook, with its own events.
    $results = DoctorCheckFns::run(Fixtures::want(manual: []), spd_healthy(), appIsProduction: true, detected: [Fixtures::cashier()]);

    expect(spd_lines($results, CheckStatus::FAIL))->toBe([])
        ->and(implode("\n", spd_lines($results, CheckStatus::PASS)))->not->toContain('Cashier');
});

it('lists an endpoint the definition does not mention', function () {
    $s = spd_healthy();
    $s = spd_snapshot($s, ['webhooks' => [...$s->webhooks, new WebhookFact('we_old', 'https://old.acme.test/hooks', ['invoice.paid'], false)]]);

    $results = DoctorCheckFns::run(Fixtures::want(manual: []), $s, appIsProduction: true);

    expect(spd_lines($results, CheckStatus::FAIL))->toBe([])
        ->and(spd_lines($results, CheckStatus::WARN))->toBe(['Webhooks: https://old.acme.test/hooks is disabled, so Stripe sends it nothing.']);
});

it('says how to get the first default portal when there is none', function () {
    $results = DoctorCheckFns::run(Fixtures::want(manual: []), spd_snapshot(spd_healthy(), ['portal' => null]), appIsProduction: true);

    expect(spd_lines($results, CheckStatus::FAIL))->toBe([
        'Portal: No default Customer Portal yet, so customers can\'t manage billing. To fix: open Settings → Billing → Customer portal in the Stripe Dashboard and click "Save changes" once (Stripe\'s API can\'t create the first default portal), then run stripe:provision again to apply your portal settings.',
    ]);
});
