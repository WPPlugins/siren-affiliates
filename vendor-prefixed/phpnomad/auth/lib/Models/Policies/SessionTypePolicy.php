<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Models\Policies;

use Siren\Vendor\PHPNomad\Auth\Enums\SessionContexts;
use Siren\Vendor\PHPNomad\Auth\Interfaces\AuthorizationPolicy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\Session;
use Siren\Vendor\PHPNomad\Auth\Interfaces\User;

class SessionTypePolicy implements AuthorizationPolicy
{
    protected string $context;

    /**
     * @param SessionContexts::* $context
     */
    public function __construct(string $context)
    {
        $this->context = $context;
    }

    public function evaluate(User $user, Session $session): bool
    {
        return $session->getContext() === $this->context;
    }
}