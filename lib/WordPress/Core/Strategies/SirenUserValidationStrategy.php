<?php

namespace Siren\WordPress\Core\Strategies;

use Siren\Roles\Grants\RoleGrants;
use Siren\Roles\Strategies\SirenUserValidationStrategy as SirenUserValidationStrategyInterface;

class SirenUserValidationStrategy implements SirenUserValidationStrategyInterface
{
    /**
     * Whether the user holds a Siren role: an administrator, or any of the
     * prefixed Siren roles such as `siren_collaborator`, by the WordPress
     * names the per-role grant table maps them to.
     */
    public function isSirenUser(int $userId): bool
    {
        $user = get_user_by('id', $userId);

        if (!$user) {
            return false;
        }

        foreach (RoleGrants::wordPressRoles() as $role) {
            if (user_can($user, $role)) {
                return true;
            }
        }

        return false;
    }
}
