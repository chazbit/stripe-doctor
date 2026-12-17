<?php

declare(strict_types=1);

/*
| stripe:provision and stripe:doctor, through the real commands with Stripe faked (StripeAccountPort).
| The safety rails are what's under test: dry run changes nothing, a live key from the wrong account
| is refused, live asks first and defaults to No, and the doctor exits 1 and emails when red.
| (REV 2026-11-15)
|
| Run:
|   ./vendor/bin/pest tests/Feature/ProvisionAndDoctorCommandsTest.php
|
| One test at a time:
|   ./vendor/bin/pest tests/Feature/ProvisionAndDoctorCommandsTest.php --filter="shows the plan on a dry run and changes nothing"
|   ./vendor/bin/pest tests/Feature/ProvisionAndDoctorCommandsTest.php --filter="refuses a live key from another account"
|   ./vendor/bin/pest tests/Feature/ProvisionAndDoctorCommandsTest.php --filter="asks before touching live and leaves it alone on no"
|   ./vendor/bin/pest tests/Feature/ProvisionAndDoctorCommandsTest.php --filter="applies every change on yes and clears the cached price ids"
|   ./vendor/bin/pest tests/Feature/ProvisionAndDoctorCommandsTest.php --filter="says so when Stripe already matches"
|   ./vendor/bin/pest tests/Feature/ProvisionAndDoctorCommandsTest.php --filter="keeps going past a failed change and exits 1"
|   ./vendor/bin/pest tests/Feature/ProvisionAndDoctorCommandsTest.php --filter="shows the portal step with the plan and exits 1 after applying the rest"
|   ./vendor/bin/pest tests/Feature/ProvisionAndDoctorCommandsTest.php --filter="says only the portal step is left on the next run"
|   ./vendor/bin/pest tests/Feature/ProvisionAndDoctorCommandsTest.php --filter="passes the doctor when everything is wired"
|   ./vendor/bin/pest tests/Feature/ProvisionAndDoctorCommandsTest.php --filter="fails the doctor and emails the report"
*/

use Chazbit\StripeDoctor\Application\Ports\DesiredStateSource;
use Chazbit\StripeDoctor\Application\Ports\StripeAccountPort;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\UpdatePortal;
use Chazbit\StripeDoctor\Domain\ValueObjects\DesiredState;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;
use Chazbit\StripeDoctor\Domain\ValueObjects\WebhookFact;
use Chazbit\StripeDoctor\Ui\Mail\DoctorReportMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Chazbit\StripeDoctor\Tests\Support\FakeStripeAccount;
use Chazbit\StripeDoctor\Tests\Support\Fixtures;
use Chazbit\StripeDoctor\Tests\Support\FixedDesiredState;

function spc_use(StripeSnapshot $snapshot, ?DesiredState $want = null): FakeStripeAccount
{
    $fake = new FakeStripeAccount($snapshot);
    app()->instance(StripeAccountPort::class, $fake);
    app()->instance(DesiredStateSource::class, new FixedDesiredState($want ?? Fixtures::want()));

    return $fake;
}

function spc_healthy(): StripeSnapshot
{
    $s = Fixtures::handBuilt(tagged: true);

    return new StripeSnapshot($s->accountId, $s->livemode, true, true, $s->prices, $s->products, $s->portal, $s->paymentMethodConfigs, [
        new WebhookFact('we_billing', 'https://acme.test/stripe/webhook/billing', Fixtures::BILLING_EVENTS, true, 'account'),
        new WebhookFact('we_connect', 'https://acme.test/stripe/webhook', ['checkout.session.completed'], true, 'connect'),
    ], []);
}

it('shows the plan on a dry run and changes nothing', function () {
    $stripe = spc_use(Fixtures::handBuilt());

    $this->artisan('stripe:provision', ['--dry-run' => true])
        ->expectsOutputToContain('LIVE account acct_LIVE')
        ->expectsOutputToContain('Dry run — nothing changed.')
        ->assertExitCode(0);

    expect($stripe->applied)->toBe([]);
});

it('refuses a live key from another account', function () {
    $s      = Fixtures::handBuilt();
    $stripe = spc_use(new StripeSnapshot('acct_SOMEONE_ELSE', true, true, true, $s->prices, $s->products, $s->portal, $s->paymentMethodConfigs, $s->webhooks, []));

    $this->artisan('stripe:provision', ['--force' => true])
        ->expectsOutputToContain('Refusing: this live key belongs to acct_SOMEONE_ELSE, but the app expects acct_LIVE.')
        ->assertExitCode(1);

    expect($stripe->applied)->toBe([]);
});

it('asks before touching live and leaves it alone on no', function () {
    $stripe = spc_use(Fixtures::handBuilt());

    $this->artisan('stripe:provision')
        ->expectsConfirmation('Apply 3 change(s) to the LIVE account acct_LIVE?', 'no')
        ->expectsOutputToContain('Nothing changed.')
        ->assertExitCode(0);

    expect($stripe->applied)->toBe([]);
});

it('applies every change on yes and clears the cached price ids', function () {
    $stripe = spc_use(Fixtures::handBuilt());
    Cache::put('stripe-doctor:price:live:acme_monthly', 'price_stale', 600);

    $this->artisan('stripe:provision')
        ->expectsConfirmation('Apply 3 change(s) to the LIVE account acct_LIVE?', 'yes')
        ->expectsOutputToContain('Done. Now run: php artisan stripe:doctor')
        ->assertExitCode(0);

    expect(count($stripe->applied))->toBe(3)
        ->and(Cache::get('stripe-doctor:price:live:acme_monthly'))->toBeNull();
});

it('says so when Stripe already matches', function () {
    $stripe = spc_use(Fixtures::handBuilt(tagged: true));

    $this->artisan('stripe:provision')
        ->expectsOutputToContain('Stripe already matches. Nothing to change.')
        ->assertExitCode(0);

    expect($stripe->applied)->toBe([]);
});

it('keeps going past a failed change and exits 1', function () {
    $stripe         = spc_use(Fixtures::handBuilt(tagged: true), Fixtures::want(monthlyCents: 1200));
    $stripe->failOn = UpdatePortal::class;

    $this->artisan('stripe:provision', ['--force' => true])
        ->expectsOutputToContain('Stripe said no (test)')
        ->expectsOutputToContain('1 change(s) failed.')
        ->assertExitCode(1);

    expect(count($stripe->applied))->toBe(1); // the new price still went in
});

it('shows the portal step with the plan and exits 1 after applying the rest', function () {
    $stripe = spc_use(Fixtures::empty());

    $this->artisan('stripe:provision', ['--force' => true])
        ->expectsOutputToContain('1. Create product "Acme Monthly"')
        ->expectsOutputToContain('Needs you first (Stripe\'s API can\'t do this):')
        ->expectsOutputToContain('☐ Customer Portal: open Settings → Billing → Customer portal in the Stripe Dashboard')
        ->expectsOutputToContain('Applied. One step still needs you (above). Do it, then run stripe:provision again.')
        ->doesntExpectOutputToContain('change(s) failed')
        ->assertExitCode(1);

    // Everything the API can do was done; the portal was never attempted.
    expect(count($stripe->applied))->toBe(5)
        ->and(implode("\n", $stripe->applied))->not->toContain('Portal');
});

it('says only the portal step is left on the next run', function () {
    // Everything matches except that the account has no default portal yet.
    $s      = spc_healthy();
    $stripe = spc_use(new StripeSnapshot($s->accountId, $s->livemode, true, true, $s->prices, $s->products, null, $s->paymentMethodConfigs, $s->webhooks, []));

    $this->artisan('stripe:provision', ['--force' => true])
        ->expectsOutputToContain('☐ Customer Portal: open Settings → Billing → Customer portal in the Stripe Dashboard')
        ->expectsOutputToContain('Nothing else to change. Do the step above, then run stripe:provision again.')
        ->doesntExpectOutputToContain('already matches')
        ->assertExitCode(1);

    expect($stripe->applied)->toBe([]);

    // A dry run shows the same step and still exits 0, like any dry run.
    $this->artisan('stripe:provision', ['--dry-run' => true])
        ->expectsOutputToContain('☐ Customer Portal: open Settings')
        ->expectsOutputToContain('Dry run — nothing changed.')
        ->assertExitCode(0);
});

it('passes the doctor when everything is wired', function () {
    spc_use(spc_healthy(), Fixtures::want(manual: []));
    Mail::fake();

    $this->artisan('stripe:doctor', ['--mail' => true, '--to' => 'owner@example.com'])
        ->assertExitCode(0);

    Mail::assertNothingSent();
});

it('fails the doctor and emails the report', function () {
    spc_use(Fixtures::handBuilt()); // no lookup keys yet → prices FAIL
    Mail::fake();

    $this->artisan('stripe:doctor', ['--mail' => true, '--to' => 'owner@example.com'])
        ->expectsOutputToContain('No active price with lookup key acme_monthly')
        ->assertExitCode(1);

    Mail::assertSent(DoctorReportMail::class, fn (DoctorReportMail $m) => $m->hasTo('owner@example.com'));
});
