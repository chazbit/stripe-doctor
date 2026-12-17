<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\Functions;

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
use Chazbit\StripeDoctor\Domain\ValueObjects\ProductSpec;
use Chazbit\StripeDoctor\Domain\ValueObjects\StripeSnapshot;

/**
 * Desired state + what Stripe has → the list of changes that would make them match.
 *
 * Pure: it never calls Stripe, so `stripe:provision --dry-run` shows exactly what would happen,
 * and running it twice in a row plans nothing the second time (idempotent by construction).
 *
 * It never deletes anything. Old prices are archived (not deleted) only when a lookup key moves
 * to a new price; extra webhook events, extra products and extra endpoints are left alone.
 *
 * Order matters and is fixed: products/prices → portal (which needs the price ids) → payment
 * methods → webhooks.
 *
 * One thing Stripe's API can't do at all is create an account's first default Customer Portal.
 * That is never planned as a change; manualSteps() says what a person has to do instead.
 */
final class ProvisionPlanFns
{
    /** How to get the first default Customer Portal, worded to follow "Customer Portal: " or "To fix: ". */
    public const FIRST_PORTAL_SAVE = 'open Settings → Billing → Customer portal in the Stripe Dashboard and click "Save changes" once '
        . '(Stripe\'s API can\'t create the first default portal), then run stripe:provision again to apply your portal settings.';

    /**
     * What a person has to do in the Stripe Dashboard before the account can match, because the
     * API can't. Shown with the plan, so nobody finds out by watching a change fail.
     *
     * @return list<string>
     */
    public static function manualSteps(DesiredState $want, StripeSnapshot $have): array
    {
        return $want->portal !== null && $have->portal === null ? ['Customer Portal: ' . self::FIRST_PORTAL_SAVE] : [];
    }

    /** @return list<Change> */
    public static function plan(DesiredState $want, StripeSnapshot $have): array
    {
        return [
            ...self::products($want, $have),
            ...self::portal($want, $have),
            ...self::paymentMethods($want, $have),
            ...self::webhooks($want, $have),
        ];
    }

    /** @return list<Change> */
    private static function products(DesiredState $want, StripeSnapshot $have): array
    {
        $changes = [];

        foreach ($want->products as $spec) {
            $current = $have->priceByLookupKey($spec->lookupKey);

            // 1) The lookup key already points at a price.
            if ($current !== null) {
                $product = $have->product($current->productId);
                if (! $current->matches($spec)) {
                    $changes[] = new CreatePrice(
                        productId: $current->productId,
                        productName: $product?->name ?? $current->productId,
                        spec: $spec,
                        replacesPriceId: $current->id,
                        replacesLabel: $current->label(),
                    );
                }
                if ($product !== null && trim($product->name) !== $spec->name) {
                    $changes[] = new RenameProduct($product->id, $product->name, $spec->name, $spec->key);
                }
                continue;
            }

            // 2) No price has the key yet — find the product (our tag, else its exact name).
            $product = $have->findProduct($spec->key, $spec->name);
            if ($product === null) {
                $changes[] = new CreateProduct($spec);
                continue;
            }

            // 3) Reuse a hand-made price that already charges exactly this (no duplicates).
            $match = self::untaggedMatch($have, $product->id, $spec);
            $changes[] = $match !== null
                ? new AdoptPrice($match, $product->id, $product->name, $spec)
                : new CreatePrice($product->id, $product->name, $spec);
        }

        return $changes;
    }

    private static function untaggedMatch(StripeSnapshot $have, string $productId, ProductSpec $spec): ?string
    {
        foreach ($have->pricesOf($productId) as $price) {
            if ($price->matches($spec) && ($price->lookupKey === null || $price->lookupKey === '')) {
                return $price->id;
            }
        }

        return null;
    }

    /** @return list<Change> */
    private static function portal(DesiredState $want, StripeSnapshot $have): array
    {
        // No default portal yet: only the dashboard can create it (see manualSteps()).
        if ($want->portal === null || $have->portal === null) {
            return [];
        }

        $ids = [];
        foreach ($want->portal->switchableLookupKeys as $key) {
            $id = self::settledPriceId($want, $have, $key);
            if ($id !== null) {
                $ids[$key] = $id;
            }
        }

        $diff = PortalFingerprintFns::desired($want->portal, $ids)->differencesFrom($have->portal->fingerprint);

        return $diff === [] ? [] : [new UpdatePortal($have->portal->id, $want->portal, $diff)];
    }

    /**
     * The price a lookup key will point at once the product changes are applied, if that price
     * already exists: the keyed price when it still matches, or the hand-made one being adopted.
     * A price that's about to be replaced (or created) isn't settled, so the portal gets updated.
     */
    private static function settledPriceId(DesiredState $want, StripeSnapshot $have, string $key): ?string
    {
        $spec = $want->productByLookupKey($key);
        if ($spec === null) {
            return null;
        }

        $keyed = $have->priceByLookupKey($key);
        if ($keyed !== null) {
            return $keyed->matches($spec) ? $keyed->id : null;
        }

        $product = $have->findProduct($spec->key, $spec->name);

        return $product === null ? null : self::untaggedMatch($have, $product->id, $spec);
    }

    /** @return list<Change> */
    private static function paymentMethods(DesiredState $want, StripeSnapshot $have): array
    {
        if ($want->paymentMethods === null) {
            return [];
        }

        $changes = [];
        foreach ($have->paymentMethodConfigs as $config) {
            if ($config->managedByPlatform) {
                continue;
            }
            $set = [];
            foreach ($config->preferenceOn as $method => $isOn) {
                if (in_array($method, $config->locked, true)) {
                    continue;
                }
                $shouldBeOn = $want->paymentMethods->wantsOn($method);
                if ($isOn !== $shouldBeOn) {
                    $set[$method] = $shouldBeOn;
                }
            }
            ksort($set);
            if ($set !== []) {
                $changes[] = new SetPaymentMethods($config->id, $config->name, $set);
            }
        }

        return $changes;
    }

    /** @return list<Change> */
    private static function webhooks(DesiredState $want, StripeSnapshot $have): array
    {
        $changes = [];
        foreach ($want->webhooks as $spec) {
            $existing = $have->webhooksAt($spec->url);
            if ($existing === []) {
                $changes[] = new CreateWebhook($spec);
                continue;
            }
            // Several endpoints at one URL: fix the first, the doctor warns about the rest.
            $endpoint = $existing[0];
            $missing  = array_values(array_filter($spec->events, fn (string $e) => ! $endpoint->receives($e)));
            if ($missing !== [] || ! $endpoint->enabled) {
                $all = in_array('*', $endpoint->events, true)
                    ? ['*']
                    : array_values(array_unique([...$endpoint->events, ...$missing]));
                $changes[] = new UpdateWebhook($endpoint->id, $endpoint->url, $all, $missing, ! $endpoint->enabled);
            }
        }

        return $changes;
    }
}
