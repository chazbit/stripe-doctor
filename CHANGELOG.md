# Changelog

## 0.1.0 (unreleased)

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
