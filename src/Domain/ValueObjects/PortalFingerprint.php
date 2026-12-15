<?php

declare(strict_types=1);

namespace Chazbit\StripeDoctor\Domain\ValueObjects;

/**
 * The Customer Portal reduced to the settings this app cares about, each as a comparable string.
 * Both sides are built into this shape — what you want (PortalFingerprintFns::desired) and what
 * Stripe has (StripePortalMapper::fingerprint) — so "is the portal right?" is one comparison,
 * used by both the planner and the doctor.
 *
 * Values are normalised: lists sorted and comma-joined, URLs without a trailing slash, 'off' for a
 * feature that's off, '-' for a setting that doesn't apply because its feature is off.
 */
final readonly class PortalFingerprint
{
    public function __construct(
        public string $invoiceHistory,
        public string $paymentMethodUpdate,
        public string $customerUpdate,
        public string $cancel,
        public string $cancelReason,
        public string $planSwitching,
        public string $proration,
        public string $scheduleAtPeriodEnd,
        public string $privacyPolicyUrl,
        public string $termsOfServiceUrl,
        public string $returnUrl,
    ) {}

    /**
     * The settings that differ from $have, by the names the dry run and the doctor print.
     *
     * @return list<string>
     */
    public function differencesFrom(self $have): array
    {
        $mine   = $this->named();
        $theirs = $have->named();

        return array_values(array_filter(array_keys($mine), fn (string $name) => $mine[$name] !== $theirs[$name]));
    }

    /** @return array<string,string> */
    private function named(): array
    {
        return [
            'invoice_history'        => $this->invoiceHistory,
            'payment_method_update'  => $this->paymentMethodUpdate,
            'customer_update'        => $this->customerUpdate,
            'cancel'                 => $this->cancel,
            'cancel_reason'          => $this->cancelReason,
            'plan_switching'         => $this->planSwitching,
            'proration'              => $this->proration,
            'schedule_at_period_end' => $this->scheduleAtPeriodEnd,
            'privacy_policy_url'     => $this->privacyPolicyUrl,
            'terms_of_service_url'   => $this->termsOfServiceUrl,
            'return_url'             => $this->returnUrl,
        ];
    }

    public static function url(string $url): string
    {
        return rtrim(trim($url), '/');
    }
}
