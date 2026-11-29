<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorInvited;
use Siren\Collaborators\Core\Models\Builder\CollaboratorBuilder;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorInvitation;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Collaborators\Core\Services\MembershipLedger;
use Siren\Core\Core\Services\CurrentMemberId;

/**
 * Puts the people a merchant invites on the collaborator list, as invited,
 * so the merchant can see who they invited.
 *
 * An invited record holds the address and what the invitation names: its
 * programs, and through {@see CollaboratorInvited} its distributors and
 * groups. It has no name and no referral code until the person accepts,
 * and accepting completes this same record
 * ({@see CollaboratorInvitationAcceptance}).
 *
 * Someone the organization already has as more than invited is left alone.
 * They only get the email, and accepting completes their record as it
 * always has.
 *
 * What the invitation names is held by the member who sent it, or by a
 * person naming no member when none is signed in, as for an API key.
 */
class InvitedCollaborators
{
    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected EventStrategy $events,
        protected MembershipLedger $ledger,
        protected ?CurrentMemberId $member = null
    ) {
    }

    /**
     * Records the invitation on the list.
     *
     * @return int|null The invited record's ID, or null when the address belongs to someone who is already more than invited.
     * @throws DatastoreErrorException
     */
    public function record(CollaboratorInvitation $invitation): ?int
    {
        $collaborator = $this->findByEmail($invitation->email) ?? $this->create($invitation->email);

        if ($collaborator->getStatus() !== Collaborator::INVITED) {
            return null;
        }

        $this->join($collaborator->getId(), $invitation);

        return $collaborator->getId();
    }

    /**
     * The invited record with this ID, or null when there is none, such as
     * after the merchant cancelled the invitation or the person accepted it.
     *
     * @throws DatastoreErrorException
     */
    public function findInvited(int $collaboratorId): ?Collaborator
    {
        $collaborator = $this->find($collaboratorId);

        return $collaborator !== null && $collaborator->getStatus() === Collaborator::INVITED ? $collaborator : null;
    }

    /**
     * Refuses a link whose invited record was cancelled or has moved on.
     *
     * A link that names no record, signed for someone who was already on
     * the list or before invited records existed, works as it always has.
     * One that names a record works only while that record is invited and
     * holds the invited address.
     *
     * @param int|null $invitedId The record the link names, if any.
     * @throws InvalidCollaboratorInvitation When the link no longer works, with a message for the person.
     * @throws DatastoreErrorException
     */
    public function assertCanAccept(?int $invitedId, string $email): void
    {
        if ($invitedId === null) {
            return;
        }

        $collaborator = $this->find($invitedId);

        if ($collaborator === null || strcasecmp(trim((string) $collaborator->getEmail()), trim($email)) !== 0) {
            throw new InvalidCollaboratorInvitation('This invitation was cancelled. Contact the organization that sent it if you think this is a mistake.');
        }

        if ($collaborator->getStatus() === Collaborator::INVITED) {
            return;
        }

        if (in_array($collaborator->getStatus(), ['active', 'pending'], true)) {
            throw new InvalidCollaboratorInvitation('You already accepted this invitation. Sign in to open your portal.');
        }

        throw new InvalidCollaboratorInvitation('This invitation can no longer be accepted. Contact the organization that sent it.');
    }

    /**
     * @throws DatastoreErrorException
     */
    public function find(int $collaboratorId): ?Collaborator
    {
        if ($collaboratorId <= 0) {
            return null;
        }

        try {
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $collaborator instanceof Collaborator ? $collaborator : null;
    }

    /**
     * Cancels the invitation by removing the invited record, with the
     * programs, distributors and groups it was put in. The link in the email
     * stops working, since it names a record that is gone.
     *
     * @return bool Whether there was an invited record to remove.
     * @throws DatastoreErrorException
     */
    public function cancel(int $collaboratorId): bool
    {
        if ($this->findInvited($collaboratorId) === null) {
            return false;
        }

        try {
            $this->collaborators->delete($collaboratorId);
        } catch (RecordNotFoundException $e) {
            return false;
        }

        return true;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function create(string $email): Collaborator
    {
        try {
            /** @var Collaborator $collaborator */
            $collaborator = $this->collaborators->create((new CollaboratorBuilder())
                ->setEmail($email)
                ->setFullName('')
                ->setNickname('')
                ->setStatus(Collaborator::INVITED)
                ->build());

            return $collaborator;
        } catch (DuplicateEntryException $e) {
            // Another request recorded the same address a moment earlier.
            $collaborator = $this->findByEmail($email);

            if ($collaborator === null) {
                throw new DatastoreErrorException('The invited collaborator could not be recorded.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }

            return $collaborator;
        }
    }

    /**
     * Adds the invited record to what the invitation names, held by the
     * member who sent it. Programs are added here, through the ledger, for
     * every program named whether or not the record is in it already. The
     * same member inviting again opens no second hold. The domains that own
     * distributors and groups add those when they hear
     * {@see CollaboratorInvited}, which carries the same cause.
     *
     * @throws DatastoreErrorException When a row or its history cannot be written.
     */
    protected function join(int $collaboratorId, CollaboratorInvitation $invitation): void
    {
        $cause = MembershipCause::person($this->member?->get());

        foreach ($invitation->programIds as $programId) {
            $this->ledger->add(MembershipPlace::program($programId), [$collaboratorId], $cause);
        }

        if ($invitation->distributorIds !== [] || $invitation->groupIds !== []) {
            $this->events->broadcast(new CollaboratorInvited($collaboratorId, $invitation->distributorIds, $invitation->groupIds, $cause));
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function findByEmail(string $email): ?Collaborator
    {
        try {
            return $this->collaborators->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }
}
