<?php

declare(strict_types=1);

/*
| ProvisionService — plan, then apply — with Stripe faked. No Laravel.
|
| Run (from the package root):
|   ./vendor/bin/pest tests/Unit/ProvisionServiceTest.php
|
| One test at a time:
|   ./vendor/bin/pest tests/Unit/ProvisionServiceTest.php --filter="plans and applies the lookup keys for a hand built account"
|   ./vendor/bin/pest tests/Unit/ProvisionServiceTest.php --filter="plans nothing for an account that already matches"
|   ./vendor/bin/pest tests/Unit/ProvisionServiceTest.php --filter="refuses a live key from another account and will not apply it"
|   ./vendor/bin/pest tests/Unit/ProvisionServiceTest.php --filter="records a failed change and still applies the rest"
|   ./vendor/bin/pest tests/Unit/ProvisionServiceTest.php --filter="explains a Stripe it cannot read"
|   ./vendor/bin/pest tests/Unit/ProvisionServiceTest.php --filter="refuses to plan when nothing is defined"
|   ./vendor/bin/pest tests/Unit/ProvisionServiceTest.php --filter="carries the manual step with the plan and applies the rest"
*/

use Chazbit\StripeDoctor\Application\Dto\AppliedChange;
use Chazbit\StripeDoctor\Application\Services\ProvisionService;
use Chazbit\StripeDoctor\Domain\Exceptions\StripeDoctorException;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\UpdatePortal;
use Chazbit\StripeDoctor\Domain\ValueObjects\DesiredState;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;
use Chazbit\StripeDoctor\Tests\Support\FakePriceIdResolver;
use Chazbit\StripeDoctor\Tests\Support\FakeStripeAccount;
use Chazbit\StripeDoctor\Tests\Support\Fixtures;
use Chazbit\StripeDoctor\Tests\Support\FixedDesiredState;

function sps_service(FakeStripeAccount $stripe, ?DesiredState $want = null, ?FakePriceIdResolver $prices = null): ProvisionService
{
    return new ProvisionService($stripe, new FixedDesiredState($want ?? Fixtures::want()), $prices ?? new FakePriceIdResolver());
}

it('plans and applies the lookup keys for a hand built account', function () {
    $stripe   = new FakeStripeAccount(Fixtures::handBuilt());
    $prices   = new FakePriceIdResolver();
    $service  = sps_service($stripe, prices: $prices);
    $progress = [];

    $plan    = $service->plan();
    $outcome = $service->apply($plan, function (AppliedChange $a) use (&$progress) { $progress[] = $a->succeeded; });

    expect($plan->isLive())->toBeTrue()
        ->and(count($plan->changes))->toBe(3)
        ->and($progress)->toBe([true, true, true])
        ->and($outcome->failureCount())->toBe(0)
        ->and($prices->forgotten)->toBe(['acme_monthly', 'acme_annual', 'acme_lifetime']);
});

it('plans nothing for an account that already matches', function () {
    expect(sps_service(new FakeStripeAccount(Fixtures::handBuilt(tagged: true)))->plan()->isEmpty())->toBeTrue();
});

it('refuses a live key from another account and will not apply it', function () {
    $s      = Fixtures::handBuilt();
    $stripe = new FakeStripeAccount(new StripeSnapshot('acct_OTHER', true, true, true, $s->prices, $s->products, $s->portal, $s->paymentMethodConfigs, $s->webhooks, []));
    $plan   = sps_service($stripe)->plan();

    expect($plan->refusal)->toBe('Refusing: this live key belongs to acct_OTHER, but the app expects acct_LIVE.')
        ->and($plan->changes)->toBe([])
        ->and(fn () => sps_service($stripe)->apply($plan))->toThrow(StripeDoctorException::class);
    expect($stripe->applied)->toBe([]);
});

it('records a failed change and still applies the rest', function () {
    $stripe         = new FakeStripeAccount(Fixtures::handBuilt(tagged: true));
    $stripe->failOn = UpdatePortal::class;
    $service        = sps_service($stripe, Fixtures::want(monthlyCents: 1200));

    $outcome = $service->apply($service->plan());

    expect($outcome->failureCount())->toBe(1)
        ->and($stripe->applied)->not->toBeEmpty()
        ->and($outcome->applied[1]->message)->toContain('Stripe said no (test)');
});

it('explains a Stripe it cannot read', function () {
    $stripe              = new FakeStripeAccount(Fixtures::handBuilt());
    $stripe->unreachable = true;

    expect(fn () => sps_service($stripe)->plan())->toThrow(StripeDoctorException::class, "Couldn't read Stripe: 401 invalid API key");
});

it('refuses to plan when nothing is defined', function () {
    $stripe  = new FakeStripeAccount(Fixtures::handBuilt());
    $service = new ProvisionService($stripe, new FixedDesiredState(null), new FakePriceIdResolver());

    expect(fn () => $service->plan())->toThrow(StripeDoctorException::class, 'Nothing to provision: no plans are defined.');
    expect($stripe->applied)->toBe([]);
});

it('carries the manual step with the plan and applies the rest', function () {
    $stripe  = new FakeStripeAccount(Fixtures::empty());
    $service = sps_service($stripe);

    $plan    = $service->plan();
    $outcome = $service->apply($plan);

    expect($plan->needsAPerson())->toBeTrue()
        ->and($plan->manualSteps[0])->toStartWith('Customer Portal: open Settings → Billing → Customer portal')
        ->and($outcome->failureCount())->toBe(0)
        ->and(count($stripe->applied))->toBe(5)
        ->and(implode("\n", $stripe->applied))->not->toContain('Portal');
});
