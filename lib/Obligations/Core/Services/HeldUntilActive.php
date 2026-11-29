<?php

namespace Siren\Obligations\Core\Services;

use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Obligations\Core\Enums\ObligationStatuses;

/**
 * Says whether a reward is earned and waits for its collaborator to be active
 * before it is paid.
 *
 * A person on their way in, whose email isn't confirmed, who waits for review
 * or who was invited, earns like anyone. Nothing pays them until they are
 * active ({@see CollaboratorAvailabilityService::mayBePaidNow()}). Their
 * reward is held while it is still owed: a draft that waits for its
 * conversion, or an approved reward that waits for a payout. Once the person
 * is active, or once the reward is paid, rejected or trashed, it is not held.
 *
 * The rewards list, a reward's page, the list's filter and the
 * `obligation.approved` webhook all read it, so each says the same thing.
 */
final class HeldUntilActive
{
    /** The reward statuses that are still owed, so can wait for the person. */
    public const OWED = [ObligationStatuses::Draft, ObligationStatuses::Approved];

    public static function applies(string $obligationStatus, ?string $collaboratorStatus): bool
    {
        return in_array($obligationStatus, self::OWED, true)
            && CollaboratorAvailabilityService::isOnTheirWayIn($collaboratorStatus);
    }
}
