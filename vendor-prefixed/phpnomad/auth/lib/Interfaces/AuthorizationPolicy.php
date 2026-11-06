<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Interfaces;

interface AuthorizationPolicy
{
    /**
     * Evaluates the policy against a given user and session.
     *
     * @param User $user
     * @param Session $session
     * @return bool True if the user is authorized, false otherwise.
     */
    public function evaluate(User $user, Session $session): bool;
}