<?php

namespace Siren\Users\Core\Interfaces;

/**
 * What the sign-in handoff between the Siren website and the app needs: the
 * secret both sides sign with, and the website's address.
 *
 * Handoffs run only when both are set. Without either, the app accepts no
 * handoff, issues none, and its sign-in screen never sends anyone to the
 * website.
 *
 * @see \Siren\Users\Service\Services\LoginHandoffService
 */
interface LoginHandoffConfigProvider
{
    /**
     * The shared signing secret, or an empty string when none is set.
     *
     * @return string
     */
    public function getSecret(): string;

    /**
     * The website's origin, such as https://www.sirenaffiliates.com, with no
     * trailing slash. Empty when none is set.
     *
     * @return string
     */
    public function getWebsiteUrl(): string;
}
