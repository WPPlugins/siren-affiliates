<?php

namespace Siren\Users\Core\Models;

use Siren\Users\Core\Enums\EntitlementStatus;

/**
 * Result of asking the entitlement authority whether an account holds an
 * active Siren subscription.
 *
 * @see \Siren\Users\Core\Interfaces\EntitlementProvider
 * @see \Siren\Users\Core\Enums\EntitlementStatus
 */
class EntitlementCheck
{
    protected string $status;

    /** @var string[] */
    protected array $entitlements;

    protected ?string $reason;

    /** @var string[] */
    protected array $lapsedBillingTypes;

    protected ?string $trialPeriodEnd;

    /**
     * @param string $status One of the EntitlementStatus constants.
     * @param string[] $entitlements Entitlement identifiers held by the account (e.g. essentials, plus).
     * @param string|null $reason Optional diagnostic detail (never shown to end users).
     * @param string[] $lapsedBillingTypes On a lapsed status, the billing types of the
     *                                     subscriptions that failed the check (e.g. trial, annual).
     * @param string|null $trialPeriodEnd When an ACTIVE trial entitles the account, its period
     *                                    end (ISO 8601) — powers the in-app countdown.
     */
    public function __construct(string $status, array $entitlements = [], ?string $reason = null, array $lapsedBillingTypes = [], ?string $trialPeriodEnd = null)
    {
        $this->status = $status;
        $this->entitlements = $entitlements;
        $this->reason = $reason;
        $this->lapsedBillingTypes = $lapsedBillingTypes;
        $this->trialPeriodEnd = $trialPeriodEnd;
    }

    /**
     * Gets the entitlement status.
     *
     * @return string One of the EntitlementStatus constants.
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Gets the entitlement identifiers held by the account.
     *
     * @return string[]
     */
    public function getEntitlements(): array
    {
        return $this->entitlements;
    }

    /**
     * Gets the diagnostic reason, if any.
     *
     * @return string|null
     */
    public function getReason(): ?string
    {
        return $this->reason;
    }

    /**
     * True when the account holds an active subscription.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->status === EntitlementStatus::Active;
    }

    /**
     * The billing types of the subscriptions that failed the check, when lapsed.
     *
     * @return string[]
     */
    public function getLapsedBillingTypes(): array
    {
        return $this->lapsedBillingTypes;
    }

    /**
     * The active trial's period end (ISO 8601), when one entitles the account.
     */
    public function getTrialPeriodEnd(): ?string
    {
        return $this->trialPeriodEnd;
    }

    /**
     * True when the lapse is PURELY a trial expiring — every lapsed
     * subscription was a trial. A mixed lapse (a paid subscription lapsed
     * too) is not a trial lapse: the paid subscription is the one the person
     * can act on, so it wins the messaging.
     */
    public function isTrialLapse(): bool
    {
        return $this->status === EntitlementStatus::Lapsed
            && $this->lapsedBillingTypes !== []
            && array_diff($this->lapsedBillingTypes, ['trial']) === [];
    }
}
