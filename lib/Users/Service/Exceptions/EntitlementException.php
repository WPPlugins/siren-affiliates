<?php

namespace Siren\Users\Service\Exceptions;

/**
 * Thrown when a login is rejected by the entitlement gate.
 *
 * Extends InvalidCredentialsException so existing catch sites keep working,
 * while carrying a machine-readable code the frontend uses to route the
 * user (to billing for a lapsed subscription, to plans when none exists).
 *
 * @see \Siren\Users\Service\Services\AuthService
 * @see \Siren\Users\Service\Rest\Login
 */
class EntitlementException extends InvalidCredentialsException
{
    /**
     * No subscription was found for the account.
     */
    public const CODE_NO_ENTITLEMENT = 'no_entitlement';

    /**
     * The account's subscription has lapsed.
     */
    public const CODE_ENTITLEMENT_LAPSED = 'entitlement_lapsed';

    /**
     * The account's only lapsed subscription(s) were trials — the person never
     * paid, so "manage billing" is the wrong door; route them to plans instead.
     */
    public const CODE_TRIAL_ENDED = 'trial_ended';

    /**
     * The entitlement authority could not be consulted (fail closed).
     */
    public const CODE_ENTITLEMENTS_UNAVAILABLE = 'entitlements_unavailable';

    protected string $entitlementCode;

    /**
     * @param string $message User-facing error message.
     * @param string $entitlementCode One of the CODE_* constants.
     */
    public function __construct(string $message, string $entitlementCode)
    {
        parent::__construct($message);

        $this->entitlementCode = $entitlementCode;
    }

    /**
     * Gets the machine-readable entitlement error code.
     *
     * @return string One of the CODE_* constants.
     */
    public function getEntitlementCode(): string
    {
        return $this->entitlementCode;
    }
}
