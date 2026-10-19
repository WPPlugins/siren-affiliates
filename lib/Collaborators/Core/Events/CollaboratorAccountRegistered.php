<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * A collaborator finished registering: they spent their invitation and now
 * have an account tied to the collaborator record of the org that invited
 * them.
 *
 * WordPress core tells the site admin about every new user registration. On
 * Siren Cloud this event is that moment, and the hosted app emails the org's
 * admins from it.
 *
 * @see \Siren\Users\Service\Rest\Register Where it is raised.
 * @see \Siren\SaaS\Collaborators\Listeners\NotifyAdminsOfCollaboratorRegistration
 */
final class CollaboratorAccountRegistered implements Event
{
    public function __construct(
        private readonly Collaborator $collaborator,
        private readonly int $orgId,
        private readonly int $userId
    ) {
    }

    /** The collaborator record the new account was tied to. */
    public function getCollaborator(): Collaborator
    {
        return $this->collaborator;
    }

    /** The org whose invitation was spent. */
    public function getOrgId(): int
    {
        return $this->orgId;
    }

    /** The account that was created. */
    public function getUserId(): int
    {
        return $this->userId;
    }

    public static function getId(): string
    {
        return 'collaborator_account_registered';
    }
}
