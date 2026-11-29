<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\MembershipCause;

/**
 * An invitation put someone on the collaborator list as invited, and named
 * the distributors and collaborator groups they join.
 *
 * The domains that own those memberships add them now, the way they would
 * when the person accepts, so the merchant sees on the list what the person
 * is invited to. Nothing about being in them counts until the person
 * accepts: an invited person earns nothing and is left out of allocations.
 * Accepting adds anything still missing.
 *
 * It names what put them there, the member who sent the invitation, so
 * each domain's ledger call keeps that cause on the hold it opens.
 */
final class CollaboratorInvited implements Event
{
    public readonly MembershipCause $cause;

    /**
     * @param list<int> $distributorIds
     * @param list<int> $groupIds
     * @param MembershipCause|null $cause The member who invited them. Null reads as a person cause naming no member, as for an API key.
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly array $distributorIds = [],
        public readonly array $groupIds = [],
        ?MembershipCause $cause = null
    ) {
        $this->cause = $cause ?? MembershipCause::person(null);
    }

    public static function getId(): string
    {
        return 'collaborator_invited';
    }
}
