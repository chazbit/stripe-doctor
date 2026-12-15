<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Ui\Console;

use Chazbit\StripeDoctor\Application\Dto\AppliedChange;
use Chazbit\StripeDoctor\Application\Services\ProvisionService;
use Chazbit\StripeDoctor\Domain\Exceptions\StripeDoctorException;
use Illuminate\Console\Command;

/**
 * php artisan stripe:provision            — show the changes, ask, apply
 * php artisan stripe:provision --dry-run  — show the changes only
 * php artisan stripe:provision --force    — apply without asking (CI)
 *
 * Makes the Stripe account behind STRIPE_SECRET_KEY match the app (ProvisionService). In live mode
 * it asks first, defaulting to No.
 */
final class StripeProvisionCommand extends Command
{
    protected $signature = 'stripe:provision
        {--dry-run : Show what would change; change nothing}
        {--force : Apply without asking}';

    protected $description = 'Make Stripe (products, prices, portal, payment methods, webhooks) match the app.';

    public function handle(ProvisionService $provision): int
    {
        try {
            $plan = $provision->plan();
        } catch (StripeDoctorException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $mode = $plan->isLive() ? 'LIVE' : 'TEST (sandbox)';
        $this->line("<options=bold>{$mode} account {$plan->accountId()}</>");

        if ($plan->refusal !== null) {
            $this->error($plan->refusal);

            return self::FAILURE;
        }

        if ($plan->isEmpty()) {
            $this->info('Stripe already matches. Nothing to change.');

            return self::SUCCESS;
        }

        $this->newLine();
        foreach ($plan->changes as $i => $change) {
            $this->line(sprintf('  %d. %s', $i + 1, $change->summary()));
        }
        $this->newLine();

        if ($this->option('dry-run')) {
            $this->comment('Dry run — nothing changed.');

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            $count    = count($plan->changes);
            $question = $plan->isLive()
                ? "Apply {$count} change(s) to the LIVE account {$plan->accountId()}?"
                : "Apply {$count} change(s) to the sandbox?";
            if (! $this->confirm($question, ! $plan->isLive())) {
                $this->comment('Nothing changed.');

                return self::SUCCESS;
            }
        }

        $outcome = $provision->apply($plan, function (AppliedChange $a): void {
            $this->line(($a->succeeded ? '  <fg=green>✓</> ' : '  <fg=red>✗</> ') . $a->message);
        });

        $this->newLine();
        if ($outcome->failureCount() > 0) {
            $this->error("{$outcome->failureCount()} change(s) failed. Fix what the messages say and run stripe:provision again (it only redoes what's still missing).");

            return self::FAILURE;
        }
        $this->info('Done. Now run: php artisan stripe:doctor');

        return self::SUCCESS;
    }
}
