<?php

namespace Siren\WordPress\Integration\Services;

/**
 * Where the Siren Cloud app lives, and the two pages the Siren Cloud screen
 * links to. Every WordPress build shows that screen: an edition as a call to
 * action, the connector as its Connection settings.
 *
 * The app defaults to Siren Cloud's production address. Define
 * SIREN_SAAS_APP_URL to point a staging or local site at another one.
 *
 * Building a link sends nothing to Siren Cloud.
 */
class SirenCloudLinks
{
    public const DEFAULT_APP_URL = 'https://api.sirenaffiliates.com';

    /**
     * The Siren Cloud app, without a trailing slash.
     */
    public function appUrl(): string
    {
        $base = defined('SIREN_SAAS_APP_URL') ? (string) constant('SIREN_SAAS_APP_URL') : self::DEFAULT_APP_URL;

        return rtrim($base, '/');
    }

    /**
     * Siren Cloud's Integrations screen, under Settings, where "Get the
     * connector" lives. Siren Cloud sends a visitor who is not signed in to
     * its sign-in page first, and then opens the screen.
     */
    public function signInUrl(): string
    {
        return $this->appUrl() . '/settings/integrations';
    }

    /**
     * Siren Cloud's sign-up page, for a merchant with no account yet. While
     * Siren Cloud has sign-up turned off, it opens the sign-in page instead.
     */
    public function signUpUrl(): string
    {
        return $this->appUrl() . '/signup';
    }
}
