<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * An invitation put someone on the collaborator list as invited, and named
 * the distributors and collaborator groups they join.
 *
 * The domains that own those memberships add them now, the way they would
 * when the person accepts, so the merchant sees on the list what the person
 * is invited to. Nothing about being in them counts until the person
 * accepts: an invited person earns nothing and is left out of allocations.
 * Accepting adds anything still missing.
 */
final class CollaboratorInvited implements Event
{
    /**
     * @param list<int> $distributorIds
     * @param list<int> $groupIds
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly array $distributorIds = [],
        public readonly array $groupIds = []
    ) {
    }

    public static function getId(): string
    {
        return 'collaborator_invited';
    }
}
