<?php

namespace Siren\Roles\Grants;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;

/**
 * The WordPress capability that carries one grant, for code that checks a
 * capability by name, such as an admin menu.
 *
 * WordPress writes a capability for each grant a user's roles hold
 * ({@see \Siren\WordPress\Integration\Listeners\SetUserPermissions}), named
 * as PHPNomad's WordPress action adapter names it: `siren_action__`, the
 * action, two underscores, and the target. A screen that checks one of these
 * opens for exactly the roles the grant table gives that grant, so no screen
 * names a role.
 */
final class WordPressCapabilities
{
    public const PREFIX = 'siren_action__';

    /**
     * @param string $action One of {@see ActionTypes}.
     * @param string $target A model class, an access marker, or 'route'.
     */
    public static function for(string $action, string $target): string
    {
        return self::PREFIX . $action . '__' . $target;
    }

    /** The capability to read a target, the one a screen that shows it checks. */
    public static function toRead(string $target): string
    {
        return self::for(ActionTypes::Read, $target);
    }
}
