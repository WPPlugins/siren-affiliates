<?php

namespace Siren\Organizations\Core\Services;

use DateTimeImmutable;
use Siren\Organizations\Core\Interfaces\OrganizationTrial;

/**
 * The default: no organization is on a trial.
 *
 * Siren Cloud binds its own answer over this one, read from the org's
 * subscription.
 */
final class NoOrganizationTrial implements OrganizationTrial
{
    public function endsAt(): ?DateTimeImmutable
    {
        return null;
    }
}
