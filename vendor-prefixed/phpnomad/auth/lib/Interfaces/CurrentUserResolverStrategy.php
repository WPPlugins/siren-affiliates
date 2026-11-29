<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Interfaces;

interface CurrentUserResolverStrategy
{
    /**
     * Gets the current user.
     *
     * @return ?User The current user, or null if there's no current user.
     */
    public function getCurrentUser(): ?User;
}