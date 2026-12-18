# Changelog

## 0.1.2

Documentation only; the code is the same as 0.1.1.

- README reorganised: both commands lead the page, and setting Stripe up from code
  (`stripe:provision`) now comes straight after the first check. It also lists the
  environment variables.
- Added `.env.example` as a reference for the variables the package reads from your app's `.env`.

## 0.1.1

Found by running `stripe:provision` against a brand-new Stripe sandbox.

- Stripe's API can't create an account's first default Customer Portal. That used to be planned
  as a change ("Create the default Customer Portal configuration") which then failed in red on
  every run. It is now shown with the plan as a step for a person, and nothing is reported as failed.
- `stripe:provision` exits 1 while that step is outstanding, so a CI run still notices.
- `stripe:doctor` says how to fix a missing default portal.
- README reorganised: both commands lead the page, and setting Stripe up from code
  (`stripe:provision`) now comes straight after the first check. It also says where the `state`
  block goes in the config file, and lists the environment variables.
- Added `.env.example` as a reference for the variables the package reads from your app's `.env`.

## 0.1.0

First public version, extracted from the Finappses codebase where it ran as StripePreflight.

- `stripe:doctor` runs with nothing defined: it checks the key against the environment, lists
  every webhook endpoint, and reports events Stripe couldn't deliver.
- Laravel Cashier is detected when installed. Its Stripe key is used, and its webhook endpoint,
  events and signing secret are checked.
- The Stripe key is read from `STRIPE_SECRET_KEY`, then Cashier's `STRIPE_SECRET`, then
  `config('services.stripe.secret')`.
- Webhook endpoints that neither the definition nor a library accounts for are listed.
- `stripe:provision` refuses to run when nothing is defined.
- New `–` (not checked) status in the report.
- The service provider is auto-discovered.
- Objects are tagged in Stripe with `stripe_doctor_key` / `stripe_doctor_scope`. Tags written
  under the old names (`preflight_key` / `preflight_scope`) are still read.
