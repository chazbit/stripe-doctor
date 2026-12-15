<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Infrastructure\Support;

use Chazbit\StripeDoctor\Application\Ports\DesiredStateSource;
use Chazbit\StripeDoctor\Domain\ValueObjects\DesiredState;
use Chazbit\StripeDoctor\Domain\ValueObjects\PaymentMethodsSpec;
use Chazbit\StripeDoctor\Domain\ValueObjects\PortalSpec;
use Chazbit\StripeDoctor\Domain\ValueObjects\ProductSpec;
use Chazbit\StripeDoctor\Domain\ValueObjects\WebhookSpec;

/**
 * Default source: config('stripe-doctor.state'). Null there means nothing is defined yet. Apps that
 * already keep prices elsewhere should bind their own DesiredStateSource instead (see README).
 */
final class ConfigDesiredStateSource implements DesiredStateSource
{
    /** @param array<string,mixed>|null $state */
    public function __construct(private readonly ?array $state) {}

    public function desiredState(): ?DesiredState
    {
        if ($this->state === null) {
            return null;
        }
        $s = $this->state;

        $products = [];
        foreach ((array) ($s['products'] ?? []) as $key => $p) {
            $products[] = new ProductSpec(
                key: (string) $key,
                name: (string) $p['name'],
                lookupKey: (string) ($p['lookup_key'] ?? $key),
                amountCents: (int) $p['amount_cents'],
                currency: (string) ($p['currency'] ?? 'usd'),
                interval: $p['interval'] ?? null,
            );
        }

        $portal = null;
        if (isset($s['portal'])) {
            $p = (array) $s['portal'];
            $portal = new PortalSpec(
                privacyPolicyUrl: (string) $p['privacy_policy_url'],
                termsOfServiceUrl: (string) $p['terms_of_service_url'],
                returnUrl: (string) $p['return_url'],
                switchableLookupKeys: array_values((array) ($p['switchable'] ?? [])),
            );
        }

        $webhooks = [];
        foreach ((array) ($s['webhooks'] ?? []) as $w) {
            $webhooks[] = new WebhookSpec(
                url: (string) $w['url'],
                events: array_values((array) $w['events']),
                connect: (bool) ($w['connect'] ?? false),
                description: (string) ($w['description'] ?? ''),
                apiVersion: $w['api_version'] ?? null,
                secretEnv: $w['secret_env'] ?? null,
            );
        }

        return new DesiredState(
            products: $products,
            portal: $portal,
            paymentMethods: isset($s['payment_methods']) ? new PaymentMethodsSpec(array_values((array) $s['payment_methods'])) : null,
            webhooks: $webhooks,
            manualChecks: array_values((array) ($s['manual_checks'] ?? [])),
            expectedLiveAccount: $s['expected_live_account'] ?? null,
        );
    }
}
