<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionReceived;
use Siren\Collaborators\Core\Factories\CollaboratorSubmissionConfigurationFactory;
use Siren\Collaborators\Core\Models\Builder\CollaboratorBuilder;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorInvitation;
use Siren\Collaborators\Core\Services\CollaboratorSubmissionService;

/**
 * Accepts an invitation: creates the person's collaborator record, or
 * completes the one the merchant made, and adds them to what the
 * invitation names.
 *
 * It goes through the same path every signup takes
 * ({@see CollaboratorSubmissionService}), under a source of its own, so the
 * programs, distributors and groups are added the way a form adds them and
 * no form's confirmation email goes out. The webhook and the activity note
 * a signup raises are raised too.
 *
 * Sending the invitation usually put the person on the collaborator list as
 * invited ({@see InvitedCollaborators}). Accepting completes that record:
 * their name goes in, and they take the status the invitation names, which
 * makes them a collaborator, with a referral code of their own.
 *
 * The person's own name and nickname replace what the record had, when they
 * give one. Their status follows the invitation only while they are new,
 * invited or pending: an active person, such as someone the merchant placed in a
 * chain, stays active. A person the merchant has since turned off,
 * rejected or deleted can't accept an old invitation.
 */
class CollaboratorInvitationAcceptance
{
    public const SOURCE = CollaboratorSubmissionComplete::INVITATION;

    /** The statuses an invitation may still be accepted under. */
    protected const ACCEPTS = ['active', 'pending', Collaborator::INVITED];

    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorSubmissionService $submissions
    ) {
    }

    /**
     * @throws InvalidCollaboratorInvitation When the person can no longer accept.
     * @throws DatastoreErrorException
     */
    public function accept(CollaboratorInvitation $invitation, ?string $fullName, ?string $nickname): Collaborator
    {
        $fullName = $this->clean($fullName);
        $nickname = $this->clean($nickname);
        $existing = $this->find($invitation->email);

        if ($existing !== null && !in_array($existing->getStatus(), self::ACCEPTS, true)) {
            throw new InvalidCollaboratorInvitation('This invitation can no longer be accepted. Contact the organization that sent it.');
        }

        // An invited record becomes a collaborator first, so everything the
        // signup raises below, such as its webhook, describes the person as
        // they are now.
        if ($existing !== null && $existing->getStatus() === Collaborator::INVITED) {
            $this->complete($existing, $invitation, $fullName, $nickname);
        }

        $builder = (new CollaboratorBuilder())
            ->setEmail($invitation->email)
            ->setFullName($fullName ?? '')
            ->setNickname($nickname ?? '')
            ->setStatus($invitation->statusOnAccept);

        $result = $this->submissions->submitCollaboratorRequest(new CollaboratorSubmissionReceived(
            $builder,
            new CollaboratorSubmissionConfigurationFactory(
                $invitation->programIds,
                true,
                null,
                $invitation->distributorIds,
                $invitation->groupIds
            ),
            self::SOURCE
        ));

        if ($result === null) {
            throw new DatastoreErrorException('The invitation could not be recorded.');
        }

        if ($result->created) {
            return $result->collaborator;
        }

        return $this->complete($result->collaborator, $invitation, $fullName, $nickname);
    }

    /**
     * Fills in what the person gave on a record that already existed, and
     * moves a pending record to the status the invitation sets.
     *
     * @throws DatastoreErrorException
     */
    protected function complete(Collaborator $collaborator, CollaboratorInvitation $invitation, ?string $fullName, ?string $nickname): Collaborator
    {
        $changes = [];

        if ($fullName !== null && $fullName !== trim((string) $collaborator->getFullName())) {
            $changes['fullName'] = $fullName;
        }

        if ($nickname !== null && $nickname !== trim((string) $collaborator->getNickname())) {
            $changes['nickname'] = $nickname;
        }

        if ($collaborator->getStatus() === Collaborator::INVITED
            || ($collaborator->getStatus() === CollaboratorInvitation::PENDING && $invitation->statusOnAccept !== CollaboratorInvitation::PENDING)) {
            $changes['status'] = $invitation->statusOnAccept;
        }

        if ($changes === []) {
            return $collaborator;
        }

        try {
            $this->collaborators->update($collaborator->getId(), $changes);
            /** @var Collaborator $updated */
            $updated = $this->collaborators->find($collaborator->getId());

            return $updated;
        } catch (RecordNotFoundException $e) {
            throw new DatastoreErrorException('The collaborator was removed while the invitation was accepted.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function find(string $email): ?Collaborator
    {
        try {
            return $this->collaborators->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }

    protected function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
