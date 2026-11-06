<?php

namespace Siren\Organizations\Core\Interfaces;

/**
 * Whether the organization in the current tenant context may reach people:
 * email collaborators, publish an application form, send payouts or add
 * team members.
 *
 * Siren Cloud starts a merchant before their email is confirmed, and
 * nothing that reaches people or money goes out until it is. Each sender
 * asks this one question, so a route added later cannot slip past it.
 * A platform with no such state answers true.
 */
interface OrganizationOutreachGate
{
    /**
     * True when the current organization may reach people now.
     */
    public function canReachPeople(): bool;
}
