<?php

namespace Siren\WordPress\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Roles\Enums\Roles;

class UpdateUserCapabilities implements CanHandle
{
    protected function addSirenCapabilities($allCapabilities, $caps, $args, $user)
    {
        if (in_array('administrator', $user->roles, true)) {
            $allCapabilities['siren_' . Roles::PlatformManager] = true;
            $allCapabilities['siren_' . Roles::ProgramManager] = true;
            $allCapabilities['siren_' . Roles::FulfillmentManager] = true;
            $allCapabilities['siren_' . Roles::CreativeManager] = true;
            $allCapabilities['siren_' . Roles::GoalManager] = true;
        }

        return $allCapabilities;
    }

    public function handle(Event $event): void
    {
        add_filter('user_has_cap', fn($allCapabilities, $caps, $args, $user) => $this->addSirenCapabilities($allCapabilities, $caps, $args, $user), 10, 4);
    }
}