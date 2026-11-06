<?php

namespace Siren\Organizations\Core\Interfaces;

use DateTimeImmutable;

/**
 * Whether the organization in the current tenant context is on a free
 * trial, and until when.
 *
 * Siren Cloud holds back some of what an organization can send while it is
 * on a trial: fewer invitations a day, and no links in the words the
 * merchant writes. A platform with no trials answers null, and nothing is
 * held back.
 */
interface OrganizationTrial
{
    /**
     * When the current organization's trial ends, or null when it is not
     * on one.
     */
    public function endsAt(): ?DateTimeImmutable;
}
