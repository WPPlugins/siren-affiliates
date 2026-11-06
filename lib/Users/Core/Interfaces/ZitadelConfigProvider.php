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

    /**
     * Gets the personal access token used for one call only: deleting a
     * login an unconfirmed signup created. It is a separate credential
     * because deleting needs `user.delete`, which the shared login service
     * account does not and should not hold. ORG_USER_MANAGER is the narrowest
     * Zitadel role with it. Empty string when not configured, and logins are
     * then left in place and the delete is retried.
     *
     * @return string
     */
    public function getErasePat(): string;

    /**
     * The app screen the link in Zitadel's confirmation email opens, without
     * a query string. Zitadel adds the account id and the code. Empty when the
     * deployment has not said where the app lives, and Zitadel then uses the
     * link from its own settings.
     *
     * @return string
     */
    public function getEmailConfirmationUrl(): string;
}
