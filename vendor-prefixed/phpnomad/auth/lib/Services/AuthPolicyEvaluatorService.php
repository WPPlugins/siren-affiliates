<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Services;

use Siren\Vendor\PHPNomad\Auth\Interfaces\AuthorizationPolicy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\Session;
use Siren\Vendor\PHPNomad\Auth\Interfaces\User;

class AuthPolicyEvaluatorService
{
    /**
     * Evaluates a set of policies for a given user and session.
     *
     * @param AuthorizationPolicy[] $policies An array of PolicyInterface objects.
     * @param User $user
     * @param Session $session
     * @return bool True if access is granted, false otherwise.
     */
    public function evaluatePolicies(array $policies, User $user, Session $session): bool {
        foreach ($policies as $policy) {
            if (!$policy->evaluate($user, $session)) {
                return false;
            }
        }

        return true;
    }
}