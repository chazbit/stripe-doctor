<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Application\Services;

use Chazbit\StripeDoctor\Application\Dto\DoctorReport;
use Chazbit\StripeDoctor\Application\Dto\WebhookDetection;
use Chazbit\StripeDoctor\Application\Ports\DesiredStateSource;
use Chazbit\StripeDoctor\Application\Ports\ExtraCheck;
use Chazbit\StripeDoctor\Application\Ports\StripeAccountPort;
use Chazbit\StripeDoctor\Application\Ports\WebhookDetector;
use Chazbit\StripeDoctor\Domain\Functions\DoctorCheckFns;
use Chazbit\StripeDoctor\Domain\ValueObjects\CheckResult;
use Throwable;

/**
 * Is this environment's Stripe wired the way the app needs? Read-only. Runs the package's checks
 * (DoctorCheckFns) plus any the app adds (ExtraCheck). Never throws: a Stripe that can't be read
 * is itself a failed check.
 *
 * Works with nothing defined (DesiredStateSource returns null): the key, the webhook endpoints
 * and failed deliveries are still checked, and the rest is reported as skipped.
 */
final class DoctorService
{
    /**
     * @param iterable<ExtraCheck>      $extraChecks
     * @param iterable<WebhookDetector> $webhookDetectors
     */
    public function __construct(
        private readonly StripeAccountPort $stripe,
        private readonly DesiredStateSource $source,
        private readonly iterable $extraChecks,
        private readonly bool $appIsProduction,
        private readonly iterable $webhookDetectors = [],
    ) {}

    public function run(): DoctorReport
    {
        try {
            $want = $this->source->desiredState();
            $have = $this->stripe->snapshot();
        } catch (Throwable $e) {
            return new DoctorReport(DoctorReport::UNKNOWN_ACCOUNT, $this->stripe->isLive(), [
                CheckResult::fail('Stripe', 'Couldn\'t read Stripe at all: ' . $e->getMessage()),
            ]);
        }

        $detection = $this->detectWebhooks();

        $results = $want === null
            ? DoctorCheckFns::runWithoutDefinition($have, $this->appIsProduction, $detection->webhooks)
            : DoctorCheckFns::run($want, $have, $this->appIsProduction, $detection->webhooks);
        $results = [...$results, ...$detection->failures];

        foreach ($this->extraChecks as $check) {
            try {
                $results = [...$results, ...$check->run($this->stripe)];
            } catch (Throwable $e) {
                $results[] = CheckResult::fail('App check', $check::class . ' crashed: ' . $e->getMessage());
            }
        }

        return new DoctorReport($have->accountId, $have->livemode, $results);
    }

    /** Like an app check, a detector that crashes becomes a failed check; it never takes the doctor down. */
    private function detectWebhooks(): WebhookDetection
    {
        $detected = [];
        $failures = [];
        foreach ($this->webhookDetectors as $detector) {
            try {
                $detected = [...$detected, ...$detector->detect()];
            } catch (Throwable $e) {
                $failures[] = CheckResult::fail('App check', $detector::class . ' crashed: ' . $e->getMessage());
            }
        }

        return new WebhookDetection($detected, $failures);
    }
}
