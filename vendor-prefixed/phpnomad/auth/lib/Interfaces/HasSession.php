<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Interfaces;

interface HasSession
{
    /**
     * Get the session.
     *
     * @return Session|null The session object if authenticated, or null if not authenticated.
     */
    public function getSession(): ?Session;

}