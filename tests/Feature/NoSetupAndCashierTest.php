<?php

declare(strict_types=1);

/*
| What a new user gets from the real service provider in a bare Laravel app: the doctor runs with
| nothing defined, provision refuses, Cashier is picked up when its route and settings exist, and the
| Stripe key is found wherever the app already keeps it. Stripe is faked (StripeAccountPort) except in
| the last test, which never reaches the network because there is no key.
|
| Cashier is not installed for these tests. What the package reads from it is a route named
| `cashier.webhook` and the `cashier.*` settings, so the tests create exactly those.
|
| Run (from the package root):
|   ./vendor/bin/pest tests/Feature/NoSetupAndCashierTest.php
|
| One test at a time:
|   ./vendor/bin/pest tests/Feature/NoSetupAndCashierTest.php --filter="registers both commands without any app code"
|   ./vendor/bin/pest tests/Feature/NoSetupAndCashierTest.php --filter="runs the doctor with nothing defined"
|   ./vendor/bin/pest tests/Feature/NoSetupAndCashierTest.php --filter="refuses to provision with nothing defined"
|   ./vendor/bin/pest tests/Feature/NoSetupAndCashierTest.php --filter="checks the Cashier endpoint when Cashier is installed"
|   ./vendor/bin/pest tests/Feature/NoSetupAndCashierTest.php --filter="warns about an empty Cashier signing secret and a missing endpoint"
|   ./vendor/bin/pest tests/Feature/NoSetupAndCashierTest.php --filter="uses the events Cashier is configured with"
|   ./vendor/bin/pest tests/Feature/NoSetupAndCashierTest.php --filter="skips the Cashier endpoint on a local address"
|   ./vendor/bin/pest tests/Feature/NoSetupAndCashierTest.php --filter="finds the Stripe key where the app already keeps it"
|   ./vendor/bin/pest tests/Feature/NoSetupAndCashierTest.php --filter="says which settings to fill when there is no key at all"
*/

use Chazbit\StripeDoctor\Application\Ports\StripeAccountPort;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;
use Chazbit\StripeDoctor\Domain\ValueObjects\WebhookFact;
use Chazbit\StripeDoctor\Infrastructure\Support\CashierWebhookDetector;
use Chazbit\StripeDoctor\Tests\Support\FakeStripeAccount;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

/**
 * A test-mode account that can take payments and has these webhook endpoints. Only Stripe is
 * faked; DesiredStateSource is left as the provider binds it, so nothing is defined.
 *
 * @param list<WebhookFact> $webhooks
 */
function nsc_stripe(array $webhooks = []): FakeStripeAccount
{
    $fake = new FakeStripeAccount(new StripeSnapshot('acct_SANDBOX', false, true, true, [], [], null, [], $webhooks, []));
    app()->instance(StripeAccountPort::class, $fake);

    return $fake;
}

/**
 * Stand in for an installed Cashier: its named webhook route and its settings.
 *
 * The root URL and scheme are forced because Testbench builds its console request before the test
 * can set APP_URL. A real `php artisan` run takes both from APP_URL, the same as `cashier:webhook`.
 */
function nsc_install_cashier(?string $webhookSecret = 'whsec_test', ?array $events = null): void
{
    URL::forceRootUrl('https://acme.test');
    URL::forceScheme('https');
    Route::post('stripe/webhook', fn () => 'ok')->name(CashierWebhookDetector::ROUTE);
    Route::getRoutes()->refreshNameLookups();

    config(['cashier.webhook.secret' => $webhookSecret, 'cashier.webhook.events' => $events]);
}

/** Everything `stripe:doctor` printed. */
function nsc_doctor_output(): string
{
    Artisan::call('stripe:doctor');

    return Artisan::output();
}

it('registers both commands without any app code', function () {
    expect(array_keys(Artisan::all()))->toContain('stripe:doctor', 'stripe:provision');
});

it('runs the doctor with nothing defined', function () {
    nsc_stripe([new WebhookFact('we_1', 'https://acme.test/hooks/stripe', ['invoice.paid'], true)]);

    $this->artisan('stripe:doctor')
        ->expectsOutputToContain('TEST Stripe account acct_SANDBOX')
        ->expectsOutputToContain('TEST key, as expected for this environment.')
        ->expectsOutputToContain('https://acme.test/hooks/stripe is enabled and receives 1 event type(s).')
        ->expectsOutputToContain('no plans are defined yet')
        ->expectsOutputToContain('No failures, 1 not checked.')
        ->assertExitCode(0);
});

it('refuses to provision with nothing defined', function () {
    $stripe = nsc_stripe();

    $this->artisan('stripe:provision', ['--force' => true])
        ->expectsOutputToContain('Nothing to provision: no plans are defined.')
        ->assertExitCode(1);

    expect($stripe->applied)->toBe([]);
});

it('checks the Cashier endpoint when Cashier is installed', function () {
    nsc_install_cashier();
    nsc_stripe([new WebhookFact('we_cashier', 'https://acme.test/stripe/webhook', CashierWebhookDetector::DEFAULT_EVENTS, true)]);

    $output = nsc_doctor_output();

    expect($output)->toContain('https://acme.test/stripe/webhook is enabled and receives the 8 event types Cashier handles.')
        ->and($output)->not->toContain('STRIPE_WEBHOOK_SECRET')
        ->and($output)->toContain('No failures, 1 not checked.');
});

it('warns about an empty Cashier signing secret and a missing endpoint', function () {
    nsc_install_cashier(webhookSecret: null);
    nsc_stripe();

    $output = nsc_doctor_output();

    // Not production, so these are warnings and the command still exits 0.
    expect($output)->toContain('! Webhooks         STRIPE_WEBHOOK_SECRET is empty, so Cashier accepts webhook calls without checking that Stripe sent them.')
        ->and($output)->toContain('! Webhooks         Cashier listens at https://acme.test/stripe/webhook, but Stripe has no endpoint there')
        ->and($output)->toContain('Run: php artisan cashier:webhook')
        ->and($output)->toContain('No failures, 2 warning(s), 1 not checked.');
});

it('uses the events Cashier is configured with', function () {
    nsc_install_cashier(events: ['invoice.paid', 'customer.deleted']);
    nsc_stripe([new WebhookFact('we_cashier', 'https://acme.test/stripe/webhook', ['invoice.paid'], true)]);

    expect(nsc_doctor_output())->toContain("https://acme.test/stripe/webhook doesn't receive customer.deleted, which Cashier handles.");
});

it('skips the Cashier endpoint on a local address', function () {
    nsc_install_cashier();
    URL::forceRootUrl('http://localhost:8080');
    URL::forceScheme('http');
    nsc_stripe();

    $output = nsc_doctor_output();

    expect($output)->toContain('– Webhooks         Cashier listens at http://localhost:8080/stripe/webhook and Stripe has no endpoint there.')
        ->and($output)->toContain('No failures, 2 not checked.');
});

it('finds the Stripe key where the app already keeps it', function () {
    config(['stripe-doctor.secret' => null, 'cashier.secret' => 'sk_live_fromCashier', 'services.stripe.secret' => 'sk_test_fromServices']);
    expect(app(StripeAccountPort::class)->isLive())->toBeTrue();   // Cashier's key wins over services.stripe

    app()->forgetInstance(StripeAccountPort::class);
    config(['cashier.secret' => null]);
    expect(app(StripeAccountPort::class)->isLive())->toBeFalse();  // falls through to services.stripe

    app()->forgetInstance(StripeAccountPort::class);
    config(['stripe-doctor.secret' => 'sk_live_own']);
    expect(app(StripeAccountPort::class)->isLive())->toBeTrue();   // its own setting wins over everything
});

it('says which settings to fill when there is no key at all', function () {
    config(['stripe-doctor.secret' => null, 'cashier.secret' => null, 'services.stripe.secret' => null]);

    $this->artisan('stripe:doctor')
        ->expectsOutputToContain('No Stripe secret key found. Set STRIPE_SECRET_KEY')
        ->assertExitCode(1);
});
