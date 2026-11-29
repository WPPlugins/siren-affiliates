<?php

namespace Siren\WordPress\Core\Strategies;

use Siren\Memberships\Core\Enums\Roles as MembershipRoles;
use Siren\Roles\Grants\RoleGrants;
use Siren\Roles\Strategies\SirenUserValidationStrategy as SirenUserValidationStrategyInterface;

class SirenUserValidationStrategy implements SirenUserValidationStrategyInterface
{
    /**
     * Whether the user is Siren staff: an administrator, or any prefixed
     * Siren role but `siren_collaborator`, by the WordPress names the
     * per-role grant table maps them to. A staff member who is also a
     * collaborator is staff.
     */
    public function isSirenStaff(int $userId): bool
    {
        $user = get_user_by('id', $userId);

        if (!$user) {
            return false;
        }

        foreach (RoleGrants::wordPressRoles() as $role => $wordPressRole) {
            if ($role !== MembershipRoles::Collaborator && user_can($user, $wordPressRole)) {
                return true;
            }
        }

        return false;
    }
}
