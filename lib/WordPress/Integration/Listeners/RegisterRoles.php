<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Auth\Events\UserPermissionsInitialized;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Roles\Enums\Roles;

/**
 * Registers the Siren staff roles a site owner can give a WordPress user.
 *
 * Each role carries only `read`, enough to open wp-admin. What it may do in
 * Siren is the Siren capabilities {@see SetUserPermissions} writes from the
 * per-role grant table. The collaborator role is added to a user when they
 * become a collaborator ({@see \Siren\WordPress\Core\Listeners\SetCollaboratorRole}).
 */
class RegisterRoles implements CanHandle
{
    /**
     * Each staff role's WordPress name and the name a site owner reads.
     *
     * @var array<string, string>
     */
    public const ROLES = [
        'siren_' . Roles::PlatformManager => 'Siren Platform Manager',
        'siren_' . Roles::ProgramManager => 'Siren Program Manager',
        'siren_' . Roles::PayoutManager => 'Siren Payout Manager',
        'siren_' . Roles::Viewer => 'Siren Viewer',
    ];

    /**
     * @param UserPermissionsInitialized $event
     * @return void
     */
    public function handle(Event $event): void
    {
        // add_role() leaves a role that already exists alone.
        foreach (self::ROLES as $role => $name) {
            add_role($role, $name, ['read' => true]);
        }
    }
}
