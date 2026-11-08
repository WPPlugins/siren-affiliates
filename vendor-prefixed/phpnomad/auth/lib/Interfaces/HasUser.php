<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Interfaces;

interface HasUser
{
    /**
     * Get the user.
     *
     * @return User|null The user object if authenticated, or null if not authenticated.
     */
    public function getUser(): ?User;
}