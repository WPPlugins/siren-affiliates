<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Models\Policies;

use Siren\Vendor\PHPNomad\Auth\Interfaces\AuthorizationPolicy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\Session;
use Siren\Vendor\PHPNomad\Auth\Interfaces\User;

class UserCanDoActionPolicy implements AuthorizationPolicy
{
    protected array $requiredPermissions;

    public function evaluate(User $user, Session $session): bool
    {
        return $user->canDoAction($session->getIntendedAction());
    }
}