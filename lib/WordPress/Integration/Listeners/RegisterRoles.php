<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Auth\Events\UserPermissionsInitialized;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class RegisterRoles implements CanHandle
{
    /**
     * @param UserPermissionsInitialized $event
     * @return void
     */
    public function handle(Event $event): void
    {
        add_role(
            'siren_platform_manager',
            'Siren Platform Manager',
            ['read' => true]
        );
    }
}