<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Infrastructure\Gateways;

use Chazbit\StripeDoctor\Application\Ports\StripeAccountPort;
use Chazbit\StripeDoctor\Domain\Exceptions\StripeDoctorException;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\AdoptPrice;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\Change;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\CreatePrice;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\CreateProduct;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\CreateWebhook;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\RenameProduct;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\SetPaymentMethods;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\UpdatePortal;
use Chazbit\StripeDoctor\Domain\ValueObjects\Change\UpdateWebhook;
use Chazbit\StripeDoctor\Domain\ValueObjects\DesiredState;
use Chazbit\StripeDoctor\Domain\ValueObjects\PaymentMethodConfigFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\PortalFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\PriceFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\ProductFact;
use Chazbit\StripeDoctor\Domain\ValueObjects\ProductSpec;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;
use Chazbit\StripeDoctor\Domain\ValueObjects\WebhookFact;
use Chazbit\StripeDoctor\Infrastructure\Mappers\StripePortalMapper;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;
use Stripe\StripeObject;

/**
 * The only class in the package that talks to Stripe. Reads go into a StripeSnapshot; writes are
 * one method per Change variant. Tags what it creates (metadata stripe_doctor_key /
 * stripe_doctor_scope) so later runs recognise it. Tags written before the package was renamed
 * (preflight_key / preflight_scope) are still read.
 */
final class StripeApiAccountGateway implements StripeAccountPort
{
    private const KEY_META          = 'stripe_doctor_key';
    private const SCOPE_META        = 'stripe_doctor_scope';
    private const LEGACY_KEY_META   = 'preflight_key';
    private const LEGACY_SCOPE_META = 'preflight_scope';

    private ?StripeClient $client = null;

    public function __construct(
        private readonly string $secretKey,
        private readonly string $apiVersion,
    ) {}

    public function isLive(): bool
    {
        return str_starts_with($this->secretKey, 'sk_live_') || str_starts_with($this->secretKey, 'rk_live_');
    }

    // ── Reads ─────────────────────────────────────────────────────────

    public function snapshot(): StripeSnapshot
    {
        $account = $this->client()->accounts->retrieve(null);

        return new StripeSnapshot(
            accountId:            (string) $account->id,
            livemode:             $this->isLive(),
            chargesEnabled:       (bool) ($account->charges_enabled ?? false),
            detailsSubmitted:     (bool) ($account->details_submitted ?? false),
            prices:               $this->prices(),
            products:             $this->products(),
            portal:               $this->portal(),
            paymentMethodConfigs: $this->paymentMethodConfigs(),
            webhooks:             $this->webhooks(),
            failedEventTypes:     $this->failedEventTypes(),
        );
    }

    public function priceIdForLookupKey(string $lookupKey): ?string
    {
        $list = $this->client()->prices->all(['lookup_keys' => [$lookupKey], 'active' => true, 'limit' => 1]);

        return isset($list->data[0]) ? (string) $list->data[0]->id : null;
    }

    public function customerExists(string $customerId): bool
    {
        try {
            $customer = $this->client()->customers->retrieve($customerId);
        } catch (InvalidRequestException $e) {
            if ($e->getStripeCode() === 'resource_missing') {
                return false; // e.g. a test-mode id under a live key
            }
            throw $e;
        }

        return ! (bool) ($customer->deleted ?? false);
    }

    /** @return list<PriceFact> */
    private function prices(): array
    {
        $out = [];
        foreach ($this->client()->prices->all(['active' => true, 'limit' => 100])->autoPagingIterator() as $p) {
            $recurring = $p->recurring ?? null;
            $out[] = new PriceFact(
                id:            (string) $p->id,
                productId:     is_string($p->product) ? $p->product : (string) ($p->product->id ?? ''),
                lookupKey:     $p->lookup_key !== null ? (string) $p->lookup_key : null,
                active:        (bool) $p->active,
                unitAmount:    $p->unit_amount !== null ? (int) $p->unit_amount : null,
                currency:      (string) $p->currency,
                interval:      $recurring !== null ? (string) $recurring->interval : null,
                intervalCount: $recurring !== null ? (int) ($recurring->interval_count ?? 1) : 1,
            );
        }

        return $out;
    }

    /** @return list<ProductFact> */
    private function products(): array
    {
        $out = [];
        foreach ($this->client()->products->all(['active' => true, 'limit' => 100])->autoPagingIterator() as $p) {
            $meta  = $p->metadata instanceof StripeObject ? $p->metadata->toArray() : (array) ($p->metadata ?? []);
            $out[] = new ProductFact((string) $p->id, (string) $p->name, (bool) $p->active, self::tag($meta, self::KEY_META, self::LEGACY_KEY_META));
        }

        return $out;
    }

    private function portal(): ?PortalFact
    {
        $list = $this->client()->billingPortal->configurations->all(['is_default' => true, 'active' => true, 'limit' => 1]);
        if (! isset($list->data[0])) {
            return null;
        }

        // Stripe leaves features.subscription_update.products OUT of the object unless asked for
        // ("Expandable" in the API reference) — without this the portal always reads as "no plan
        // switching" and provision would update it forever.
        $config = $this->client()->billingPortal->configurations->retrieve(
            (string) $list->data[0]->id,
            ['expand' => ['features.subscription_update.products']],
        );

        return new PortalFact((string) $config->id, StripePortalMapper::fingerprint($config->toArray()));
    }

    /** @return list<PaymentMethodConfigFact> */
    private function paymentMethodConfigs(): array
    {
        $out = [];
        foreach ($this->client()->paymentMethodConfigurations->all(['limit' => 100])->autoPagingIterator() as $c) {
            $data = $c->toArray();
            if (! ($data['active'] ?? true)) {
                continue;
            }
            $pref = $effective = $locked = [];
            foreach ($data as $method => $value) {
                if (! is_array($value) || ! isset($value['display_preference']) || ! is_array($value['display_preference'])) {
                    continue;
                }
                $dp = $value['display_preference'];
                $pref[$method]      = ($dp['preference'] ?? 'none') === 'on';
                $effective[$method] = ($dp['value'] ?? 'off') === 'on';
                if (($dp['overridable'] ?? null) === false) {
                    $locked[] = $method;
                }
            }
            $out[] = new PaymentMethodConfigFact(
                id:                (string) $data['id'],
                name:              (string) ($data['name'] ?? $data['id']),
                isDefault:         (bool) ($data['is_default'] ?? false),
                managedByPlatform: ! empty($data['application']) || ! empty($data['parent']),
                preferenceOn:      $pref,
                effectiveOn:       $effective,
                locked:            $locked,
            );
        }

        return $out;
    }

    /** @return list<WebhookFact> */
    private function webhooks(): array
    {
        $out = [];
        foreach ($this->client()->webhookEndpoints->all(['limit' => 100])->autoPagingIterator() as $w) {
            $meta  = $w->metadata instanceof StripeObject ? $w->metadata->toArray() : (array) ($w->metadata ?? []);
            $out[] = new WebhookFact(
                id:         (string) $w->id,
                url:        (string) $w->url,
                events:     array_values(array_map('strval', (array) ($w->enabled_events ?? []))),
                enabled:    ($w->status ?? 'enabled') === 'enabled',
                scope:      self::tag($meta, self::SCOPE_META, self::LEGACY_SCOPE_META),
                apiVersion: $w->api_version !== null ? (string) $w->api_version : null,
            );
        }

        return $out;
    }

    /**
     * Event types Stripe hasn't managed to deliver to at least one endpoint, from 24h ago up to
     * 15 minutes ago (so a first attempt still in flight isn't counted).
     *
     * @return list<string>
     */
    private function failedEventTypes(): array
    {
        $now  = time();
        $list = $this->client()->events->all([
            'delivery_success' => false,
            'created'          => ['gte' => $now - 86400, 'lte' => $now - 900],
            'limit'            => 100,
        ]);

        return array_values(array_map(fn ($e) => (string) $e->type, $list->data));
    }

    // ── Writes ────────────────────────────────────────────────────────

    public function apply(Change $change, DesiredState $want): string
    {
        return match (true) {
            $change instanceof CreateProduct     => $this->createProduct($change),
            $change instanceof CreatePrice       => $this->createPrice($change),
            $change instanceof AdoptPrice        => $this->adoptPrice($change),
            $change instanceof RenameProduct     => $this->renameProduct($change),
            $change instanceof UpdatePortal      => $this->updatePortal($change),
            $change instanceof SetPaymentMethods => $this->setPaymentMethods($change),
            $change instanceof CreateWebhook     => $this->createWebhook($change),
            $change instanceof UpdateWebhook     => $this->updateWebhook($change),
            default => throw new StripeDoctorException('Unknown change type ' . $change::class),
        };
    }

    private function createProduct(CreateProduct $c): string
    {
        $product = $this->client()->products->create([
            'name'     => $c->spec->name,
            'metadata' => [self::KEY_META => $c->spec->key],
        ]);
        $price = $this->client()->prices->create($this->priceParams((string) $product->id, $c->spec));

        return "Created product {$product->id} and price {$price->id} ({$c->spec->lookupKey})";
    }

    private function createPrice(CreatePrice $c): string
    {
        $price = $this->client()->prices->create($this->priceParams($c->productId, $c->spec));
        $this->tagProduct($c->productId, $c->spec->key);

        if ($c->replacesPriceId !== null) {
            $this->client()->prices->update($c->replacesPriceId, ['active' => false]);

            return "Created price {$price->id} ({$c->spec->lookupKey}); archived {$c->replacesPriceId}";
        }

        return "Created price {$price->id} ({$c->spec->lookupKey})";
    }

    private function adoptPrice(AdoptPrice $c): string
    {
        $this->client()->prices->update($c->priceId, [
            'lookup_key'          => $c->spec->lookupKey,
            'transfer_lookup_key' => true,
            'metadata'            => [self::KEY_META => $c->spec->key],
        ]);
        $this->tagProduct($c->productId, $c->spec->key);

        return "Tagged {$c->priceId} as {$c->spec->lookupKey}";
    }

    private function renameProduct(RenameProduct $c): string
    {
        $this->client()->products->update($c->productId, [
            'name'     => $c->to,
            'metadata' => [self::KEY_META => $c->key],
        ]);

        return "Renamed {$c->productId} to \"{$c->to}\"";
    }

    private function updatePortal(UpdatePortal $c): string
    {
        if ($c->configurationId === null) {
            throw new StripeDoctorException(
                'There is no default Customer Portal configuration yet. Open Settings → Billing → Customer portal in the '
                . 'Stripe Dashboard and click Save once (that creates the default), then run stripe:provision again.'
            );
        }

        // Resolve the switchable lookup keys now — prices may have been created moments ago.
        $byProduct = [];
        if ($c->spec->switchableLookupKeys !== []) {
            $prices = $this->client()->prices->all([
                'lookup_keys' => array_values($c->spec->switchableLookupKeys),
                'active'      => true,
                'limit'       => 100,
            ]);
            foreach ($prices->data as $p) {
                $productId = is_string($p->product) ? $p->product : (string) $p->product->id;
                $byProduct[$productId][] = (string) $p->id;
            }
            if (count($prices->data) !== count($c->spec->switchableLookupKeys)) {
                throw new StripeDoctorException('Portal plan switching needs prices for ' . implode(', ', $c->spec->switchableLookupKeys) . ' — create them first.');
            }
        }

        $this->client()->billingPortal->configurations->update(
            $c->configurationId,
            StripePortalMapper::requestBody($c->spec, $byProduct),
        );

        return "Updated Customer Portal {$c->configurationId}";
    }

    private function setPaymentMethods(SetPaymentMethods $c): string
    {
        $params = [];
        foreach ($c->set as $method => $on) {
            $params[$method] = ['display_preference' => ['preference' => $on ? 'on' : 'off']];
        }
        $this->client()->paymentMethodConfigurations->update($c->configurationId, $params);

        return "Updated payment methods in \"{$c->configurationName}\"";
    }

    private function createWebhook(CreateWebhook $c): string
    {
        $params = [
            'url'            => $c->spec->url,
            'enabled_events' => array_values($c->spec->events),
            'connect'        => $c->spec->connect,
            'description'    => $c->spec->description !== '' ? $c->spec->description : 'Managed by stripe-doctor',
            'metadata'       => [self::SCOPE_META => $c->spec->scope()],
        ];
        if ($c->spec->apiVersion !== null && $c->spec->apiVersion !== '') {
            $params['api_version'] = $c->spec->apiVersion;
        }

        $endpoint = $this->client()->webhookEndpoints->create($params);
        $env      = $c->spec->secretEnv !== null ? "{$c->spec->secretEnv}=" : '';

        return "Created webhook {$endpoint->id}. SIGNING SECRET (shown once — put it in .env now): {$env}{$endpoint->secret}";
    }

    private function updateWebhook(UpdateWebhook $c): string
    {
        $this->client()->webhookEndpoints->update($c->endpointId, [
            'enabled_events' => $c->events,
            'disabled'       => false,
        ]);

        return "Updated webhook {$c->endpointId}";
    }

    // ── Helpers ───────────────────────────────────────────────────────

    /** @return array<string,mixed> */
    private function priceParams(string $productId, ProductSpec $spec): array
    {
        $params = [
            'product'             => $productId,
            'unit_amount'         => $spec->amountCents,
            'currency'            => strtolower($spec->currency),
            'lookup_key'          => $spec->lookupKey,
            'transfer_lookup_key' => true,
            'metadata'            => [self::KEY_META => $spec->key],
        ];
        if ($spec->interval !== null) {
            $params['recurring'] = ['interval' => $spec->interval];
        }

        return $params;
    }

    private function tagProduct(string $productId, string $key): void
    {
        $this->client()->products->update($productId, ['metadata' => [self::KEY_META => $key]]);
    }

    /** @param array<string,mixed> $meta */
    private static function tag(array $meta, string $name, string $legacyName): ?string
    {
        $value = $meta[$name] ?? $meta[$legacyName] ?? null;

        return $value !== null ? (string) $value : null;
    }

    private function client(): StripeClient
    {
        if ($this->secretKey === '') {
            throw StripeDoctorException::noSecretKey();
        }

        return $this->client ??= new StripeClient([
            'api_key'        => $this->secretKey,
            'stripe_version' => $this->apiVersion,
        ]);
    }
}
