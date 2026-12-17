# Stripe Doctor

[![tests](https://github.com/chazbit/stripe-doctor/actions/workflows/tests.yml/badge.svg)](https://github.com/chazbit/stripe-doctor/actions)
[![Packagist](https://img.shields.io/packagist/v/chazbit/stripe-doctor)](https://packagist.org/packages/chazbit/stripe-doctor)
[![License](https://img.shields.io/packagist/l/chazbit/stripe-doctor)](LICENSE)

**Check your Laravel app's Stripe setup, and build it from code.** Two artisan commands:

- **`stripe:doctor` reads.** It tells you what's wrong with your Stripe account: a test key in
  production, dead webhooks, undelivered events. It changes nothing and needs no setup.
- **`stripe:provision` writes.** It sets up your products, prices, Customer Portal, payment
  methods and webhook endpoints in Stripe from one config file, the same way in your sandbox
  and in live. No clicking through the dashboard twice.

```bash
composer require chazbit/stripe-doctor
```

That's the whole install. Works with or without [Laravel Cashier](https://laravel.com/docs/billing).

## Check: `stripe:doctor`

```bash
php artisan stripe:doctor
```

There is nothing to configure before the first run. It reads your Stripe account and prints
what it found:

```
LIVE Stripe account acct_1AbCdEfGhIjKlMnO

✓ Keys             LIVE key, as expected for this environment.
✓ Account          LIVE account acct_1AbCdEfGhIjKlMnO.
✓ Account          Can accept payments.
✗ Webhooks         STRIPE_WEBHOOK_SECRET is empty, so Cashier accepts webhook calls without checking that Stripe sent them.
✗ Webhooks         Cashier listens at https://example.com/stripe/webhook, but Stripe has no endpoint there, so Cashier never hears about payments or cancellations. Run: php artisan cashier:webhook
✓ Deliveries       No failed webhook deliveries in the last 24 hours.
– Plans            Prices, the Customer Portal and payment methods weren't checked: no plans are defined yet (README, "Define your plans").

2 FAILURE(S), 0 warning(s), 1 not checked.
```

`✓` is fine, `!` is worth a look, `✗` means money or access is at risk, `☐` is a dashboard
setting Stripe's API can't read, and `–` is something that wasn't checked, with the reason.
The command exits with code 1 when anything is `✗`, so it works in CI and on a schedule.

With no setup it checks:

- **The key against the environment.** A test key in production fails. A live key anywhere
  else is a warning.
- **The account can take payments.**
- **Every webhook endpoint Stripe has:** whether it's enabled, what it receives, and whether
  two endpoints point at the same URL.
- **Events Stripe couldn't deliver** in the last 24 hours.

Once you define your plans (next section), it also checks every price, the Customer Portal,
payment methods and your webhook endpoints against that definition.

## Set up: `stripe:provision`

Describe your Stripe account once, in code. `stripe:provision` makes the real account match
it, and `stripe:doctor` checks the account against the same definition from then on.

### Define your plans

Publish the config:

```bash
php artisan vendor:publish --tag=stripe-doctor-config
```

```php
// In config/stripe-doctor.php, replace the line   'state' => null,   with this:
'state' => [
    // Your live account id. A live key from any other account is refused.
    'expected_live_account' => 'acct_1AbCdEfGhIjKlMnO',

    'products' => [
        'monthly'  => ['name' => 'Acme Monthly',  'lookup_key' => 'acme_monthly',  'amount_cents' => 1000,  'interval' => 'month'],
        'annual'   => ['name' => 'Acme Yearly',   'lookup_key' => 'acme_annual',   'amount_cents' => 9900,  'interval' => 'year'],
        'lifetime' => ['name' => 'Acme Lifetime', 'lookup_key' => 'acme_lifetime', 'amount_cents' => 29900], // no interval = one-time
    ],

    'portal' => [
        'privacy_policy_url'   => 'https://example.com/privacy',
        'terms_of_service_url' => 'https://example.com/terms',
        'return_url'           => 'https://example.com/billing',
        'switchable'           => ['acme_monthly', 'acme_annual'], // plans a customer may switch between
    ],

    'payment_methods' => ['card', 'link'],

    'webhooks' => [
        [
            'url'        => 'https://example.com/stripe/webhook',
            'events'     => ['checkout.session.completed', 'invoice.paid', 'customer.subscription.deleted'],
            'secret_env' => 'STRIPE_WEBHOOK_SECRET', // printed next to the signing secret when the endpoint is created
        ],
    ],

    // Settings Stripe's API can't read. Printed as a checklist.
    'manual_checks' => ['Retries: cancel the subscription when all retries fail'],
],
```

Every section is optional. `currency` defaults to `usd`. A webhook can also take `connect`
(listen to connected accounts), `description` and `api_version`.

### Apply it

```bash
php artisan stripe:provision --dry-run   # show the changes, change nothing
php artisan stripe:provision             # show the changes, then ask
php artisan stripe:provision --force     # apply without asking (CI)
```

On a new account, the definition above plans this:

```
TEST (sandbox) account acct_1AbCdEfGhIjKlMnO

  1. Create product "Acme Monthly" with price $10.00/month (acme_monthly)
  2. Create product "Acme Yearly" with price $99.00/year (acme_annual)
  3. Create product "Acme Lifetime" with price $299.00 once (acme_lifetime)
  4. Payment methods "Default": turn OFF affirm, amazon_pay, cashapp, klarna
  5. Create webhook https://example.com/stripe/webhook (your account; checkout.session.completed, invoice.paid, customer.subscription.deleted)

  Needs you first (Stripe's API can't do this):
  ☐ Customer Portal: open Settings → Billing → Customer portal in the Stripe Dashboard and click "Save changes" once (Stripe's API can't create the first default portal), then run stripe:provision again to apply your portal settings.

 Apply 5 change(s) to the sandbox? (yes/no) [yes]:
```

Point it at your live key and it plans the same thing there, so what you tested is what
production runs.

- **It asks first,** and on a live account the default answer is No.
- **It never deletes.** A price that changed is replaced by a new one; the old one is
  archived and existing subscribers keep it.
- **It's safe to run twice.** The second run says "Stripe already matches."
- **It adopts what you built by hand.** Existing products and prices that match are tagged, not duplicated.
- **It refuses the wrong account.** A live key that doesn't belong to `expected_live_account` stops it.
- **It refuses when nothing is defined.** It never guesses what to create.
- **One click is yours on a new account.** Stripe's API can't create an account's first default
  Customer Portal. If you define `portal` and the account has none, the plan says so up front:
  open Settings → Billing → Customer portal in the Stripe Dashboard, click "Save changes" once,
  and run `stripe:provision` again. Everything else is applied in the meantime.

A new webhook endpoint's signing secret is printed once, because Stripe only shows it once.
Copy it into your `.env` when it appears.

### If your prices already live somewhere

A second copy of your price list is how the two drift apart. Build the definition from the
config you already have by binding your own source in a service provider:

```php
use Chazbit\StripeDoctor\Application\Ports\DesiredStateSource;

$this->app->bind(DesiredStateSource::class, MyStripeDefinition::class);
```

`MyStripeDefinition::desiredState()` returns a `DesiredState` value object. Return `null`
for "nothing defined yet".

### Charge by lookup key

Prices are found by lookup key, so no `price_…` id ever lives in `.env`, and the same key
works in the sandbox and in live:

```php
use Chazbit\StripeDoctor\Application\Ports\PriceIdResolver;

$priceId = app(PriceIdResolver::class)->priceId('acme_monthly');
```

Use `$priceId` wherever you would have pasted a price id. The answer is cached for ten
minutes (`price_cache_seconds`), and `stripe:provision` clears the cache when it changes a price.

## Environment variables

Nothing is required if Cashier's `STRIPE_SECRET` is already set. Otherwise add what you need
to your app's `.env` (the same list is in [`.env.example`](.env.example)):

```dotenv
# Your Stripe secret key: sk_test_... locally, sk_live_... in production.
STRIPE_SECRET_KEY=

# The signing secret stripe:provision prints once when it creates your webhook endpoint (whsec_...).
# The name is whatever you put in 'secret_env' for that webhook.
STRIPE_WEBHOOK_SECRET=

# Optional. Where `stripe:doctor --mail` sends a failing report.
STRIPE_DOCTOR_ALERT_EMAIL=

# Optional. The Stripe API version this package's calls are pinned to.
# STRIPE_API_VERSION=2025-06-30.basil
```

The Stripe key is taken from the first of these that is set:

1. `STRIPE_SECRET_KEY` (this package's own setting)
2. Cashier's `STRIPE_SECRET`
3. `config('services.stripe.secret')`

For `stripe:doctor` alone, a restricted key needs read access to the account, products, prices,
Customer Portal configurations, payment method configurations, webhook endpoints and events.
`stripe:provision` also needs write access to those it changes.

## With Laravel Cashier

If [Cashier](https://laravel.com/docs/billing) is installed, Stripe Doctor finds it and also checks:

- an endpoint exists in Stripe for Cashier's webhook route, and it's enabled
- the endpoint receives every event Cashier handles (the list in `cashier.webhook.events`)
- `STRIPE_WEBHOOK_SECRET` is set. Cashier only verifies Stripe's signature when it is.

In production these are failures. Anywhere else they're warnings, because a laptop or a staging
box may not be wired to Stripe on purpose. On an `http://` address such as `http://localhost`
the endpoint check is skipped.

Cashier is not a dependency. Without it, none of this runs.

## Run it every night

```php
// routes/console.php
Schedule::command('stripe:doctor --mail')->dailyAt('06:10');
```

`--mail` emails the report only when something failed. Set the address with
`STRIPE_DOCTOR_ALERT_EMAIL`, or pass `--to=you@example.com`.

## Your own checks

Add a check that only your app can make, such as "every customer id in our database exists in
this Stripe mode":

```php
use Chazbit\StripeDoctor\Application\Ports\ExtraCheck;
use Chazbit\StripeDoctor\Application\Ports\StripeAccountPort;
use Chazbit\StripeDoctor\Domain\ValueObjects\CheckResult;

final class CustomersExistCheck implements ExtraCheck
{
    public function run(StripeAccountPort $stripe): array
    {
        return $stripe->customerExists('cus_123')
            ? [CheckResult::pass('Customers', 'cus_123 exists in this mode.')]
            : [CheckResult::fail('Customers', 'cus_123 is missing in this mode.')];
    }
}

// in a service provider
$this->app->tag([CustomersExistCheck::class], 'stripe-doctor.checks');
```

A check that throws is reported as a failure; it never takes the doctor down.

## What it can't do

- **Verify a signing secret is the right one.** Stripe shows a webhook secret once and never
  again, so the doctor can tell you one is missing, not that it's wrong. Failed deliveries are
  how a wrong secret shows up.
- **Read these dashboard settings:** retry rules, customer emails, Connect OAuth settings, and
  which source a hand-made webhook listens to. List them under `manual_checks` to get a reminder.
- **Fix anything from `stripe:doctor`.** It is read-only. `stripe:provision` is the command that writes.

## Requirements

PHP 8.3 or newer, Laravel 11, 12 or 13, and `stripe/stripe-php` 21.

## Testing

```bash
composer install
./vendor/bin/pest
```

Unit tests are plain PHP. Feature tests boot a bare Laravel app with a fake Stripe account,
so no Stripe key is needed and nothing is sent to Stripe.

## How it's built

```
src/
  Domain/          pure: no Stripe, no Laravel
    ValueObjects/    what you want (DesiredState and its specs), what Stripe has (StripeSnapshot and its facts)
    Functions/       DoctorCheckFns (want + have → results), ProvisionPlanFns (want + have → changes)
  Application/     DoctorService, ProvisionService, and the ports apps can implement
  Infrastructure/  StripeApiAccountGateway (the only class that calls Stripe), the service provider, Cashier detection
  Ui/              the two artisan commands and the report email
```

The doctor and the planner are pure functions over two value objects, which is why the test
suite never needs Stripe.

## License

MIT. See [LICENSE](LICENSE).