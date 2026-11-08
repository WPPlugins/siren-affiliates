<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Events;

use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use Siren\Vendor\PHPNomad\Auth\Traits\WithUser;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class UserPermissionsInitialized implements Event
{
    use WithUser;

    public function __construct(User $user)
    {
        $this->user = $user;
    }

    public static function getId(): string
    {
        return 'user_permissions_initialized';
    }
}