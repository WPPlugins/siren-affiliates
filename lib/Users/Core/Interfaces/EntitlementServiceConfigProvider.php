<?php

namespace Siren\Users\Core\Interfaces;

/**
 * Provides connection configuration for the HTTP entitlement provider.
 *
 * @see \Siren\Users\Service\Providers\HttpEntitlementProvider
 */
interface EntitlementServiceConfigProvider
{
    /**
     * Gets the entitlement service base URL
     * (e.g. https://auth.sirenaffiliates.com), without a trailing slash.
     * Empty string when not configured.
     *
     * @return string
     */
    public function getBaseUrl(): string;

    /**
     * Gets the service token used to authenticate with the entitlement
     * service. Empty string when not configured.
     *
     * @return string
     */
    public function getServiceToken(): string;
}
