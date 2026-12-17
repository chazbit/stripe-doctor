<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\Functions;

use Chazbit\StripeDoctor\Domain\ValueObjects\CheckResult;
use Chazbit\StripeDoctor\Domain\ValueObjects\CheckStatus;
use Chazbit\StripeDoctor\Domain\ValueObjects\DesiredState;
use Chazbit\StripeDoctor\Domain\ValueObjects\DetectedWebhook;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;
use Chazbit\StripeDoctor\Domain\ValueObjects\WebhookFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\WebhookSpec;

/**
 * Is this environment's Stripe wired the way the app needs? Read-only, pure.
 *
 * FAIL means real money or real access is at risk (wrong key, missing price, webhooks failing);
 * WARN means it works but deserves a look; MANUAL is the short list the Stripe API can't read;
 * SKIPPED is something that wasn't checked here, with the reason.
 *
 * Two entry points: run() when the app has defined what Stripe should look like, and
 * runWithoutDefinition() for the first minute after `composer require`, when it hasn't.
 */
final class DoctorCheckFns
{
    private const FAILED_DELIVERY_HELP = 'Stripe Dashboard → Developers → Webhooks → the endpoint → Event deliveries shows why (usually a wrong signing secret or the app returning errors).';

    /**
     * @param list<DetectedWebhook> $detected webhook routes a library exposes (Cashier); checked unless $want already lists that URL
     * @return list<CheckResult>
     */
    public static function run(DesiredState $want, StripeSnapshot $have, bool $appIsProduction, array $detected = []): array
    {
        $declared   = array_map(fn (WebhookSpec $w) => self::normalUrl($w->url), $want->webhooks);
        $undeclared = array_values(array_filter(
            $detected,
            fn (DetectedWebhook $d) => ! in_array(self::normalUrl($d->url), $declared, true),
        ));

        $accountedFor = [...$declared, ...array_map(fn (DetectedWebhook $d) => self::normalUrl($d->url), $undeclared)];

        return [
            ...self::keyAndAccount($want->expectedLiveAccount, $have, $appIsProduction, suggestPinning: true),
            ...self::products($want, $have),
            ...self::portal($want, $have),
            ...self::paymentMethods($want, $have),
            ...self::webhooks($want, $have),
            ...self::detectedWebhooks($undeclared, $have, $appIsProduction),
            ...self::otherWebhooks($have, $accountedFor),
            ...self::deliveries($have),
            ...array_map(fn (string $m) => CheckResult::manual('Dashboard', $m), $want->manualChecks),
        ];
    }

    /**
     * The checks that need nothing defined: the key against the environment, the webhook endpoints
     * Stripe has, and events it couldn't deliver. Prices, the portal and payment methods are
     * reported as skipped, because there is nothing to compare them with.
     *
     * @param list<DetectedWebhook> $detected
     * @return list<CheckResult>
     */
    public static function runWithoutDefinition(StripeSnapshot $have, bool $appIsProduction, array $detected = []): array
    {
        return [
            ...self::keyAndAccount(null, $have, $appIsProduction, suggestPinning: false),
            ...self::detectedWebhooks($detected, $have, $appIsProduction),
            ...self::otherWebhooks($have, array_map(fn (DetectedWebhook $d) => self::normalUrl($d->url), $detected)),
            ...self::deliveries($have),
            CheckResult::skipped('Plans', 'Prices, the Customer Portal and payment methods weren\'t checked: no plans are defined yet (README, "Define your plans").'),
        ];
    }

    /** @param list<CheckResult> $results */
    public static function hasFailures(array $results): bool
    {
        foreach ($results as $r) {
            if ($r->status === CheckStatus::FAIL) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param bool $suggestPinning warn when a live key has no expected account to be checked against
     *                             (only useful once the app has a definition to put that account in)
     * @return list<CheckResult>
     */
    private static function keyAndAccount(?string $expectedLiveAccount, StripeSnapshot $have, bool $production, bool $suggestPinning): array
    {
        $out  = [];
        $mode = $have->livemode ? 'LIVE' : 'TEST';

        if ($production && ! $have->livemode) {
            $out[] = CheckResult::fail('Keys', 'Production is using a TEST key — nobody can actually pay you.');
        } elseif (! $production && $have->livemode) {
            $out[] = CheckResult::warn('Keys', 'A LIVE key outside production — real cards get charged from here.');
        } else {
            $out[] = CheckResult::pass('Keys', "{$mode} key, as expected for this environment.");
        }

        if ($have->livemode && $expectedLiveAccount !== null && $expectedLiveAccount !== $have->accountId) {
            $out[] = CheckResult::fail('Account', "Live key belongs to {$have->accountId}, expected {$expectedLiveAccount}.");
        } elseif ($have->livemode && $expectedLiveAccount === null && $suggestPinning) {
            $out[] = CheckResult::warn('Account', "Live account {$have->accountId}. Set the expected live account so a key from the wrong account is caught.");
        } else {
            $out[] = CheckResult::pass('Account', "{$mode} account {$have->accountId}.");
        }

        if ($have->chargesEnabled && $have->detailsSubmitted) {
            $out[] = CheckResult::pass('Account', 'Can accept payments.');
        } else {
            $msg   = 'Stripe hasn\'t enabled charges on this account yet (Settings → Business → Account status).';
            $out[] = $have->livemode ? CheckResult::fail('Account', $msg) : CheckResult::warn('Account', $msg);
        }

        return $out;
    }

    /** @return list<CheckResult> */
    private static function products(DesiredState $want, StripeSnapshot $have): array
    {
        $out = [];
        foreach ($want->products as $spec) {
            $price = $have->priceByLookupKey($spec->lookupKey);
            if ($price === null) {
                $out[] = CheckResult::fail('Prices', "No active price with lookup key {$spec->lookupKey} — run stripe:provision.");
                continue;
            }
            if (! $price->matches($spec)) {
                $out[] = CheckResult::fail('Prices', "{$spec->lookupKey} charges {$price->label()}, should be {$spec->priceLabel()} — run stripe:provision.");
                continue;
            }
            $product = $have->product($price->productId);
            if ($product !== null && trim($product->name) !== $spec->name) {
                $out[] = CheckResult::warn('Prices', "{$spec->lookupKey} is right, but its product is named \"{$product->name}\" (receipts say that), not \"{$spec->name}\".");
                continue;
            }
            $out[] = CheckResult::pass('Prices', "{$spec->lookupKey} → {$price->id} charges {$spec->priceLabel()}.");
        }

        return $out;
    }

    /** @return list<CheckResult> */
    private static function portal(DesiredState $want, StripeSnapshot $have): array
    {
        if ($want->portal === null) {
            return [];
        }
        if ($have->portal === null) {
            return [CheckResult::fail('Portal', 'No default Customer Portal yet, so customers can\'t manage billing. To fix: ' . ProvisionPlanFns::FIRST_PORTAL_SAVE)];
        }

        $ids = [];
        foreach ($want->portal->switchableLookupKeys as $key) {
            $price = $have->priceByLookupKey($key);
            if ($price !== null) {
                $ids[$key] = $price->id;
            }
        }
        $diff = PortalFingerprintFns::desired($want->portal, $ids)->differencesFrom($have->portal->fingerprint);

        // Plan switching names prices by lookup key; until those keys exist it can't be checked, and
        // the missing keys are already a failure above — don't send anyone hunting in the portal.
        $unkeyed = count($ids) < count($want->portal->switchableLookupKeys);
        if ($unkeyed) {
            $diff = array_values(array_diff($diff, ['plan_switching']));
        }

        $results = $diff === []
            ? [CheckResult::pass('Portal', 'Customer Portal matches' . ($unkeyed ? ' (plan switching checked once the lookup keys exist).' : '.'))]
            : [CheckResult::fail('Portal', 'Customer Portal differs: ' . implode(', ', $diff) . ' — run stripe:provision.')];

        return $results;
    }

    /** @return list<CheckResult> */
    private static function paymentMethods(DesiredState $want, StripeSnapshot $have): array
    {
        if ($want->paymentMethods === null) {
            return [];
        }

        $out   = [];
        $owned = array_filter($have->paymentMethodConfigs, fn ($c) => ! $c->managedByPlatform);
        if ($owned === []) {
            return [CheckResult::warn('Payment methods', 'Couldn\'t read any payment method configuration.')];
        }

        foreach ($owned as $config) {
            $on         = array_keys(array_filter($config->effectiveOn));
            $unexpected = array_values(array_diff($on, $want->paymentMethods->on));
            $missing    = array_values(array_diff($want->paymentMethods->on, $on));

            if (! in_array('card', $on, true) && $want->paymentMethods->wantsOn('card')) {
                $out[] = CheckResult::fail('Payment methods', "\"{$config->name}\" has cards OFF — nobody can pay.");
            } elseif ($unexpected !== []) {
                $out[] = CheckResult::fail('Payment methods', "\"{$config->name}\" also offers " . implode(', ', $unexpected) . ' — run stripe:provision.');
            } elseif ($missing !== []) {
                $out[] = CheckResult::warn('Payment methods', "\"{$config->name}\" doesn't offer " . implode(', ', $missing) . ' (may need setup in Stripe, e.g. a verified domain).');
            } else {
                $out[] = CheckResult::pass('Payment methods', "\"{$config->name}\": " . implode(', ', $on) . '.');
            }
        }

        return $out;
    }

    /** @return list<CheckResult> */
    private static function webhooks(DesiredState $want, StripeSnapshot $have): array
    {
        $out = [];
        foreach ($want->webhooks as $spec) {
            $found = $have->webhooksAt($spec->url);
            if ($found === []) {
                $out[] = CheckResult::fail('Webhooks', "No endpoint at {$spec->url} — Stripe can't tell the app anything. Run stripe:provision.");
                continue;
            }

            $endpoint = $found[0];
            $missing  = array_values(array_filter($spec->events, fn (string $e) => ! $endpoint->receives($e)));
            $who      = $spec->connect ? 'connected accounts' : 'your account';

            if (! $endpoint->enabled) {
                $out[] = CheckResult::fail('Webhooks', "{$spec->url} is disabled.");
            } elseif ($missing !== []) {
                $out[] = CheckResult::fail('Webhooks', "{$spec->url} doesn't receive " . implode(', ', $missing) . '.');
            } elseif ($endpoint->scope !== null && $endpoint->scope !== $spec->scope()) {
                $out[] = CheckResult::fail('Webhooks', "{$spec->url} listens to the wrong source; it must listen to {$who}.");
            } else {
                $out[] = CheckResult::pass('Webhooks', "{$spec->url} is enabled and receives " . implode(', ', $spec->events) . '.');
            }

            if (count($found) > 1) {
                $out[] = self::duplicateWarning(count($found), $spec->url);
            }
            if ($endpoint->scope === null) {
                $out[] = CheckResult::manual('Webhooks', "Confirm {$spec->url} listens to events from {$who} (Developers → Webhooks; Stripe's API doesn't say).");
            }
        }

        return $out;
    }

    /**
     * Webhook routes a library exposes. A problem here breaks billing in production and is only
     * worth a look anywhere else (a laptop or a staging box may not be wired to Stripe on purpose).
     *
     * @param list<DetectedWebhook> $detected
     * @return list<CheckResult>
     */
    private static function detectedWebhooks(array $detected, StripeSnapshot $have, bool $production): array
    {
        $problem = fn (string $message): CheckResult => $production
            ? CheckResult::fail('Webhooks', $message)
            : CheckResult::warn('Webhooks', $message);

        $out = [];
        foreach ($detected as $d) {
            if (! $d->secretConfigured) {
                $out[] = $problem("{$d->secretEnv} is empty, so {$d->owner} accepts webhook calls without checking that Stripe sent them.");
            }

            $found = $have->webhooksAt($d->url);
            if ($found === [] && ! $d->looksPublic()) {
                $out[] = CheckResult::skipped('Webhooks', "{$d->owner} listens at {$d->url} and Stripe has no endpoint there. That's expected on a machine Stripe can't reach; forward events with the Stripe CLI instead.");
                continue;
            }
            if ($found === []) {
                $out[] = $problem("{$d->owner} listens at {$d->url}, but Stripe has no endpoint there, so {$d->owner} never hears about payments or cancellations. Run: {$d->createWith}");
                continue;
            }

            $endpoint = $found[0];
            $missing  = array_values(array_filter($d->events, fn (string $e) => ! $endpoint->receives($e)));

            if (! $endpoint->enabled) {
                $out[] = $problem("{$d->url} is disabled, so {$d->owner} hears nothing.");
            } elseif ($missing !== []) {
                $out[] = $problem("{$d->url} doesn't receive " . implode(', ', $missing) . ", which {$d->owner} handles.");
            } else {
                $out[] = CheckResult::pass('Webhooks', "{$d->url} is enabled and receives the " . count($d->events) . " event types {$d->owner} handles.");
            }

            if (count($found) > 1) {
                $out[] = self::duplicateWarning(count($found), $d->url);
            }
        }

        return $out;
    }

    /**
     * Every endpoint Stripe has that neither the definition nor a library accounts for: is it
     * switched on, and what does it get? Nothing is expected of these, so nothing here can fail.
     *
     * @param list<string> $accountedFor normalised URLs already checked above
     * @return list<CheckResult>
     */
    private static function otherWebhooks(StripeSnapshot $have, array $accountedFor): array
    {
        if ($have->webhooks === [] && $accountedFor === []) {
            return [CheckResult::warn('Webhooks', 'Stripe has no webhook endpoints in this mode. If the app relies on webhooks (most billing does), it is hearing nothing.')];
        }

        $others = array_values(array_filter(
            $have->webhooks,
            fn (WebhookFact $w) => ! in_array(self::normalUrl($w->url), $accountedFor, true),
        ));

        $out = [];
        foreach ($others as $w) {
            $what    = $w->receives('*') ? 'every event type' : count($w->events) . ' event type(s)';
            $version = $w->apiVersion !== null ? ", API version {$w->apiVersion}" : '';
            $out[]   = $w->enabled
                ? CheckResult::pass('Webhooks', "{$w->url} is enabled and receives {$what}{$version}.")
                : CheckResult::warn('Webhooks', "{$w->url} is disabled, so Stripe sends it nothing.");
        }

        $perUrl = array_count_values(array_map(fn (WebhookFact $w) => self::normalUrl($w->url), $others));
        foreach ($perUrl as $url => $count) {
            if ($count > 1) {
                $out[] = self::duplicateWarning($count, $url);
            }
        }

        return $out;
    }

    /** @return list<CheckResult> */
    private static function deliveries(StripeSnapshot $have): array
    {
        if ($have->failedEventTypes === []) {
            return [CheckResult::pass('Deliveries', 'No failed webhook deliveries in the last 24 hours.')];
        }

        $counts = array_count_values($have->failedEventTypes);
        arsort($counts);
        $list = implode(', ', array_map(fn ($type, $n) => "{$type} ×{$n}", array_keys($counts), $counts));

        return [CheckResult::fail(
            'Deliveries',
            count($have->failedEventTypes) . " event(s) Stripe couldn't deliver in the last 24 hours ({$list}). " . self::FAILED_DELIVERY_HELP,
        )];
    }

    private static function duplicateWarning(int $count, string $url): CheckResult
    {
        return CheckResult::warn('Webhooks', "{$count} endpoints point at {$url} — every event arrives more than once.");
    }

    private static function normalUrl(string $url): string
    {
        return rtrim($url, '/');
    }
}
