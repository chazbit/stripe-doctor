<?php

declare(strict_types=1);

/*
| DoctorCheckFns::runWithoutDefinition — what `stripe:doctor` reports straight after
| `composer require`, before any plans are defined. Pure; no Stripe, no Laravel.
|
| Run (from the package root):
|   ./vendor/bin/pest tests/Unit/DoctorWithoutDefinitionTest.php
|
| One test at a time:
|   ./vendor/bin/pest tests/Unit/DoctorWithoutDefinitionTest.php --filter="reports on a brand new account with nothing defined"
|   ./vendor/bin/pest tests/Unit/DoctorWithoutDefinitionTest.php --filter="fails production running on a test key with nothing defined"
|   ./vendor/bin/pest tests/Unit/DoctorWithoutDefinitionTest.php --filter="lists every endpoint and warns about disabled and duplicated ones"
|   ./vendor/bin/pest tests/Unit/DoctorWithoutDefinitionTest.php --filter="still fails events Stripe could not deliver"
|   ./vendor/bin/pest tests/Unit/DoctorWithoutDefinitionTest.php --filter="passes the Cashier endpoint when it is wired and does not list it twice"
|   ./vendor/bin/pest tests/Unit/DoctorWithoutDefinitionTest.php --filter="fails a missing Cashier endpoint in production and only warns elsewhere"
|   ./vendor/bin/pest tests/Unit/DoctorWithoutDefinitionTest.php --filter="names the events the Cashier endpoint does not receive"
|   ./vendor/bin/pest tests/Unit/DoctorWithoutDefinitionTest.php --filter="reports an empty Cashier signing secret"
|   ./vendor/bin/pest tests/Unit/DoctorWithoutDefinitionTest.php --filter="skips a Cashier route on a machine Stripe cannot reach"
*/

use Chazbit\StripeDoctor\Domain\Functions\DoctorCheckFns;
use Chazbit\StripeDoctor\Domain\ValueObjects\CheckResult;
use Chazbit\StripeDoctor\Domain\ValueObjects\CheckStatus;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;
use Chazbit\StripeDoctor\Domain\ValueObjects\WebhookFact;
use Chazbit\StripeDoctor\Infrastructure\Support\CashierWebhookDetector;
use Chazbit\StripeDoctor\Tests\Support\Fixtures;

/** @return list<string> "area: message" for every result with that status */
function dwd_lines(array $results, CheckStatus $status): array
{
    return array_values(array_map(
        fn (CheckResult $r) => "{$r->area}: {$r->message}",
        array_filter($results, fn (CheckResult $r) => $r->status === $status),
    ));
}

/**
 * A live account that can take payments and has these webhook endpoints, with nothing else set up.
 *
 * @param list<WebhookFact> $webhooks
 * @param list<string>      $failedEventTypes
 */
function dwd_account(array $webhooks = [], bool $live = true, array $failedEventTypes = []): StripeSnapshot
{
    return new StripeSnapshot('acct_LIVE', $live, true, true, [], [], null, [], $webhooks, $failedEventTypes);
}

function dwd_cashier_endpoint(array $events = CashierWebhookDetector::DEFAULT_EVENTS, bool $enabled = true): WebhookFact
{
    return new WebhookFact('we_cashier', Fixtures::CASHIER_URL, $events, $enabled);
}

it('reports on a brand new account with nothing defined', function () {
    $results = DoctorCheckFns::runWithoutDefinition(Fixtures::empty(), appIsProduction: false);

    expect(DoctorCheckFns::hasFailures($results))->toBeFalse()
        ->and(dwd_lines($results, CheckStatus::PASS))->toBe([
            'Keys: TEST key, as expected for this environment.',
            'Account: TEST account acct_SANDBOX.',
            'Account: Can accept payments.',
            'Deliveries: No failed webhook deliveries in the last 24 hours.',
        ])
        ->and(dwd_lines($results, CheckStatus::WARN))->toBe([
            'Webhooks: Stripe has no webhook endpoints in this mode. If the app relies on webhooks (most billing does), it is hearing nothing.',
        ])
        ->and(dwd_lines($results, CheckStatus::SKIPPED))->toBe([
            'Plans: Prices, the Customer Portal and payment methods weren\'t checked: no plans are defined yet (README, "Define your plans").',
        ]);
});

it('fails production running on a test key with nothing defined', function () {
    $results = DoctorCheckFns::runWithoutDefinition(dwd_account(live: false), appIsProduction: true);

    expect(dwd_lines($results, CheckStatus::FAIL))->toBe(['Keys: Production is using a TEST key — nobody can actually pay you.']);
});

it('lists every endpoint and warns about disabled and duplicated ones', function () {
    $results = DoctorCheckFns::runWithoutDefinition(dwd_account([
        new WebhookFact('we_1', 'https://acme.test/hooks/stripe', ['invoice.paid', 'charge.refunded'], true, null, '2025-06-30.basil'),
        new WebhookFact('we_2', 'https://acme.test/hooks/everything', ['*'], true),
        new WebhookFact('we_3', 'https://old.acme.test/hooks', ['invoice.paid'], false),
        new WebhookFact('we_4', 'https://acme.test/hooks/stripe/', ['invoice.paid'], true),
    ]), appIsProduction: true);

    expect(DoctorCheckFns::hasFailures($results))->toBeFalse()
        ->and(dwd_lines($results, CheckStatus::PASS))->toContain(
            'Webhooks: https://acme.test/hooks/stripe is enabled and receives 2 event type(s), API version 2025-06-30.basil.',
            'Webhooks: https://acme.test/hooks/everything is enabled and receives every event type.',
        )
        ->and(dwd_lines($results, CheckStatus::WARN))->toContain(
            'Webhooks: https://old.acme.test/hooks is disabled, so Stripe sends it nothing.',
            'Webhooks: 2 endpoints point at https://acme.test/hooks/stripe — every event arrives more than once.',
        );
});

it('still fails events Stripe could not deliver', function () {
    $results = DoctorCheckFns::runWithoutDefinition(
        dwd_account([new WebhookFact('we_1', 'https://acme.test/hooks/stripe', ['*'], true)], failedEventTypes: ['invoice.paid', 'invoice.paid']),
        appIsProduction: true,
    );
    $fails = dwd_lines($results, CheckStatus::FAIL);

    expect(count($fails))->toBe(1)
        ->and($fails[0])->toStartWith("Deliveries: 2 event(s) Stripe couldn't deliver in the last 24 hours (invoice.paid ×2).");
});

it('passes the Cashier endpoint when it is wired and does not list it twice', function () {
    $results = DoctorCheckFns::runWithoutDefinition(dwd_account([dwd_cashier_endpoint()]), appIsProduction: true, detected: [Fixtures::cashier()]);
    $passes  = dwd_lines($results, CheckStatus::PASS);

    expect(DoctorCheckFns::hasFailures($results))->toBeFalse()
        ->and($passes)->toContain('Webhooks: https://acme.test/stripe/webhook is enabled and receives the 8 event types Cashier handles.')
        ->and(count(array_filter($passes, fn (string $l) => str_contains($l, 'https://acme.test/stripe/webhook'))))->toBe(1);
});

it('fails a missing Cashier endpoint in production and only warns elsewhere', function () {
    $message = 'Webhooks: Cashier listens at https://acme.test/stripe/webhook, but Stripe has no endpoint there, so Cashier never hears about payments or cancellations. Run: php artisan cashier:webhook';

    $production = DoctorCheckFns::runWithoutDefinition(dwd_account(), appIsProduction: true, detected: [Fixtures::cashier()]);
    $staging    = DoctorCheckFns::runWithoutDefinition(dwd_account(live: false), appIsProduction: false, detected: [Fixtures::cashier()]);

    expect(dwd_lines($production, CheckStatus::FAIL))->toBe([$message])
        ->and(dwd_lines($staging, CheckStatus::FAIL))->toBe([])
        ->and(dwd_lines($staging, CheckStatus::WARN))->toBe([$message]);
});

it('names the events the Cashier endpoint does not receive', function () {
    $endpoint = dwd_cashier_endpoint(['customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted', 'customer.updated', 'customer.deleted']);
    $results  = DoctorCheckFns::runWithoutDefinition(dwd_account([$endpoint]), appIsProduction: true, detected: [Fixtures::cashier()]);

    expect(dwd_lines($results, CheckStatus::FAIL))->toBe([
        "Webhooks: https://acme.test/stripe/webhook doesn't receive payment_method.automatically_updated, invoice.payment_action_required, invoice.payment_succeeded, which Cashier handles.",
    ]);

    $disabled = DoctorCheckFns::runWithoutDefinition(dwd_account([dwd_cashier_endpoint(enabled: false)]), appIsProduction: true, detected: [Fixtures::cashier()]);

    expect(dwd_lines($disabled, CheckStatus::FAIL))->toBe(['Webhooks: https://acme.test/stripe/webhook is disabled, so Cashier hears nothing.']);
});

it('reports an empty Cashier signing secret', function () {
    $cashier = Fixtures::cashier(secretConfigured: false);
    $message = 'Webhooks: STRIPE_WEBHOOK_SECRET is empty, so Cashier accepts webhook calls without checking that Stripe sent them.';

    $production = DoctorCheckFns::runWithoutDefinition(dwd_account([dwd_cashier_endpoint()]), appIsProduction: true, detected: [$cashier]);
    $local      = DoctorCheckFns::runWithoutDefinition(dwd_account([dwd_cashier_endpoint()], live: false), appIsProduction: false, detected: [$cashier]);

    expect(dwd_lines($production, CheckStatus::FAIL))->toBe([$message])
        ->and(dwd_lines($local, CheckStatus::WARN))->toBe([$message]);
});

it('skips a Cashier route on a machine Stripe cannot reach', function () {
    $cashier = Fixtures::cashier('http://localhost:8080/stripe/webhook');
    $results = DoctorCheckFns::runWithoutDefinition(Fixtures::empty(), appIsProduction: false, detected: [$cashier]);

    expect(DoctorCheckFns::hasFailures($results))->toBeFalse()
        ->and(dwd_lines($results, CheckStatus::WARN))->toBe([])
        ->and(dwd_lines($results, CheckStatus::SKIPPED)[0])->toBe(
            "Webhooks: Cashier listens at http://localhost:8080/stripe/webhook and Stripe has no endpoint there. That's expected on a machine Stripe can't reach; forward events with the Stripe CLI instead."
        );
});
