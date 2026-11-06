<?php

namespace Siren\Organizations\Core\Services;

use Siren\Organizations\Core\Interfaces\OrganizationOutreachGate;

/**
 * The default gate: every organization may reach people.
 *
 * A platform where an organization can exist before its owner proves their
 * email, such as Siren Cloud, binds its own gate over this one.
 */
final class OpenOrganizationOutreachGate implements OrganizationOutreachGate
{
    public function canReachPeople(): bool
    {
        return true;
    }
}
