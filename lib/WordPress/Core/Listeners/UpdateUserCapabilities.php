<?php

namespace Siren\WordPress\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Roles\Enums\Roles;

/**
 * Counts every administrator as a Siren Platform Manager.
 *
 * Code outside Siren's grant table, such as an older add-on, may still ask
 * whether a user is a platform manager by that capability. What an
 * administrator may do in Siren comes from their own row in the grant table
 * ({@see \Siren\Roles\Grants\RoleGrants}), which holds every action
 * WordPress serves.
 */
class UpdateUserCapabilities implements CanHandle
{
    protected function addSirenCapabilities($allCapabilities, $caps, $args, $user)
    {
        if (in_array('administrator', $user->roles, true)) {
            $allCapabilities['siren_' . Roles::PlatformManager] = true;
        }

        return $allCapabilities;
    }

    public function handle(Event $event): void
    {
        add_filter('user_has_cap', fn($allCapabilities, $caps, $args, $user) => $this->addSirenCapabilities($allCapabilities, $caps, $args, $user), 10, 4);
    }
}
