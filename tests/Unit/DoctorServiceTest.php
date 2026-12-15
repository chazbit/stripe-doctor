<?php

declare(strict_types=1);

/*
| DoctorService and its text report, with Stripe faked. No Laravel.
|
| Run (from the package root):
|   ./vendor/bin/pest tests/Unit/DoctorServiceTest.php
|
| One test at a time:
|   ./vendor/bin/pest tests/Unit/DoctorServiceTest.php --filter="fails an account without lookup keys"
|   ./vendor/bin/pest tests/Unit/DoctorServiceTest.php --filter="turns a crashing app check into a failure"
|   ./vendor/bin/pest tests/Unit/DoctorServiceTest.php --filter="reports a Stripe it cannot read as one failure"
|   ./vendor/bin/pest tests/Unit/DoctorServiceTest.php --filter="renders a report with the manual checks and totals"
|   ./vendor/bin/pest tests/Unit/DoctorServiceTest.php --filter="runs with nothing defined and says what it did not check"
|   ./vendor/bin/pest tests/Unit/DoctorServiceTest.php --filter="turns a crashing webhook detector into a failure"
*/

use Chazbit\StripeDoctor\Application\Ports\ExtraCheck;
use Chazbit\StripeDoctor\Application\Ports\StripeAccountPort;
use Chazbit\StripeDoctor\Application\Services\DoctorService;
use Chazbit\StripeDoctor\Domain\ValueObjects\CheckStatus;
use Chazbit\StripeDoctor\Ui\Support\DoctorReportText;
use Chazbit\StripeDoctor\Tests\Support\FakeStripeAccount;
use Chazbit\StripeDoctor\Tests\Support\Fixtures;
use Chazbit\StripeDoctor\Tests\Support\FixedDesiredState;
use Chazbit\StripeDoctor\Tests\Support\FixedWebhookDetector;

function sds_doctor(FakeStripeAccount $stripe, array $extra = []): DoctorService
{
    return new DoctorService($stripe, new FixedDesiredState(Fixtures::want()), $extra, appIsProduction: true);
}

it('fails an account without lookup keys', function () {
    $report = sds_doctor(new FakeStripeAccount(Fixtures::handBuilt()))->run();

    expect($report->hasFailures())->toBeTrue()
        ->and($report->accountId)->toBe('acct_LIVE')
        ->and($report->count(CheckStatus::FAIL))->toBe(3)
        ->and($report->withStatus(CheckStatus::PASS))->not->toBeEmpty();
});

it('turns a crashing app check into a failure', function () {
    $crashing = new class implements ExtraCheck {
        public function run(StripeAccountPort $stripe): array { throw new RuntimeException('boom'); }
    };
    $report = sds_doctor(new FakeStripeAccount(Fixtures::handBuilt(tagged: true)), [$crashing])->run();
    $fails  = $report->withStatus(CheckStatus::FAIL);

    expect($fails[count($fails) - 1]->message)->toContain('crashed: boom');
});

it('reports a Stripe it cannot read as one failure', function () {
    $stripe              = new FakeStripeAccount(Fixtures::handBuilt());
    $stripe->unreachable = true;
    $report              = sds_doctor($stripe)->run();

    expect($report->accountWasRead())->toBeFalse()
        ->and(count($report->results))->toBe(1)
        ->and($report->results[0]->message)->toContain('401 invalid API key')
        ->and(DoctorReportText::render($report))->toStartWith('Stripe account: could not be read');
});

it('renders a report with the manual checks and totals', function () {
    $text = DoctorReportText::render(sds_doctor(new FakeStripeAccount(Fixtures::handBuilt()))->run());

    expect($text)->toStartWith('LIVE Stripe account acct_LIVE')
        ->and($text)->toContain("Check by hand in the Stripe Dashboard (the API can't read these):")
        ->and($text)->toContain('  ☐ Retries: cancel the subscription when all retries fail')
        ->and($text)->toContain('Customer Portal matches (plan switching checked once the lookup keys exist).')
        ->and($text)->toContain('3 FAILURE(S)');
});

it('runs with nothing defined and says what it did not check', function () {
    $doctor = new DoctorService(new FakeStripeAccount(Fixtures::handBuilt()), new FixedDesiredState(null), [], appIsProduction: true);
    $report = $doctor->run();
    $text   = DoctorReportText::render($report);

    expect($report->hasFailures())->toBeFalse()
        ->and($report->count(CheckStatus::SKIPPED))->toBe(1)
        ->and($text)->toContain("– Plans            Prices, the Customer Portal and payment methods weren't checked: no plans are defined yet")
        ->and($text)->toContain('✓ Webhooks         https://acme.test/stripe/webhook/billing is enabled and receives')
        ->and($text)->toContain('No failures, 1 not checked.')
        ->and($text)->not->toContain('All green.');
});

it('turns a crashing webhook detector into a failure', function () {
    $doctor = new DoctorService(
        new FakeStripeAccount(Fixtures::handBuilt(tagged: true)),
        new FixedDesiredState(null),
        [],
        appIsProduction: true,
        webhookDetectors: [new FixedWebhookDetector([], crashes: true)],
    );
    $fails = $doctor->run()->withStatus(CheckStatus::FAIL);

    expect(count($fails))->toBe(1)
        ->and($fails[0]->message)->toContain('FixedWebhookDetector crashed: route cache is broken (test)');
});
