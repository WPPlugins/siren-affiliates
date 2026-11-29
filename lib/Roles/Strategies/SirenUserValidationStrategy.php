<?php

namespace Siren\Roles\Strategies;

interface SirenUserValidationStrategy
{
    /**
     * Whether the user is Siren staff: an administrator, or a Siren role
     * other than collaborator. The collaborator role alone is not staff.
     */
    public function isSirenStaff(int $userId): bool;
}
