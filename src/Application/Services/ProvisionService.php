<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Application\Services;

use Chazbit\StripeDoctor\Application\Dto\AppliedChange;
use Chazbit\StripeDoctor\Application\Dto\ProvisionOutcome;
use Chazbit\StripeDoctor\Application\Dto\ProvisionPlan;
use Chazbit\StripeDoctor\Application\Ports\DesiredStateSource;
use Chazbit\StripeDoctor\Application\Ports\PriceIdResolver;
use Chazbit\StripeDoctor\Application\Ports\StripeAccountPort;
use Chazbit\StripeDoctor\Domain\Exceptions\StripeDoctorException;
use Chazbit\StripeDoctor\Domain\Functions\ProvisionPlanFns;
use Throwable;

/**
 * Make the Stripe account match the desired state, in two steps so a person can look in between:
 * plan() reads Stripe and works out the changes; apply() makes them.
 *
 * Idempotent (a second plan is empty) and never deletes — a replaced price is archived and existing
 * subscribers keep it. A live key from any account other than the expected one is refused, and so
 * is a run with nothing defined: this never guesses what to create.
 */
final class ProvisionService
{
    public function __construct(
        private readonly StripeAccountPort $stripe,
        private readonly DesiredStateSource $source,
        private readonly PriceIdResolver $prices,
    ) {}

    /** @throws StripeDoctorException when nothing is defined, or Stripe can't be read */
    public function plan(): ProvisionPlan
    {
        $want = $this->source->desiredState() ?? throw StripeDoctorException::nothingDefined();
        try {
            $have = $this->stripe->snapshot();
        } catch (Throwable $e) {
            throw StripeDoctorException::couldNotRead($e);
        }

        $refusal = $have->livemode && $want->expectedLiveAccount !== null && $want->expectedLiveAccount !== $have->accountId
            ? StripeDoctorException::wrongLiveAccount($have->accountId, $want->expectedLiveAccount)->getMessage()
            : null;

        return $refusal !== null
            ? new ProvisionPlan($want, $have, [], $refusal)
            : new ProvisionPlan($want, $have, ProvisionPlanFns::plan($want, $have), null, ProvisionPlanFns::manualSteps($want, $have));
    }

    /**
     * Apply every change in order; a failure is recorded and the rest still run.
     *
     * @param (callable(AppliedChange):void)|null $onEach called after each change, for live progress
     * @throws StripeDoctorException for a refused plan
     */
    public function apply(ProvisionPlan $plan, ?callable $onEach = null): ProvisionOutcome
    {
        if ($plan->refusal !== null) {
            throw new StripeDoctorException($plan->refusal);
        }

        $applied = [];
        foreach ($plan->changes as $change) {
            try {
                $result = AppliedChange::succeeded($change, $this->stripe->apply($change, $plan->want));
            } catch (Throwable $e) {
                $result = AppliedChange::failed($change, $e->getMessage());
            }
            $applied[] = $result;
            if ($onEach !== null) {
                $onEach($result);
            }
        }

        $this->prices->forget(array_map(fn ($p) => $p->lookupKey, $plan->want->products));

        return new ProvisionOutcome($applied);
    }
}
