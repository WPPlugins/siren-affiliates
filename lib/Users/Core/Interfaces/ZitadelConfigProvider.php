<?php

namespace Siren\Users\Core\Interfaces;

/**
 * Provides Zitadel connection configuration for the Zitadel identity provider.
 *
 * @see \Siren\Users\Service\Providers\ZitadelIdentityProvider
 */
interface ZitadelConfigProvider
{
    /**
     * Gets the Zitadel issuer base URL (e.g. https://auth.novatori.us),
     * without a trailing slash. Empty string when not configured.
     *
     * @return string
     */
    public function getIssuer(): string;

    /**
     * Gets the personal access token of the login service account used to
     * drive the Session API. Empty string when not configured.
     *
     * @return string
     */
    public function getLoginPat(): string;

    /**
     * Gets the personal access token of the management service account used to
     * CREATE users (User Service v2). This needs a stronger grant than the
     * login PAT (user-write, not just login), so it is a separate credential.
     * Empty string when not configured — provisioning is then unavailable.
     *
     * @return string
     */
    public function getManagementPat(): string;
}
