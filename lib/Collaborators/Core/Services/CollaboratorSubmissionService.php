<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorApprovedOnSignup;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionReceived;
use Siren\Collaborators\Core\Enums\MembershipOutcome;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorMemberships;
use Siren\Collaborators\Core\Models\CollaboratorSubmissionResult;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipPlace;

/**
 * Records a sign-up from any form: Siren's own registration form, Gravity
 * Forms, Ninja Forms, Siren Cloud's application page, or a connected site's
 * form that Siren Cloud records.
 *
 * The form decides whether a new collaborator starts active or pending, and
 * whether a collaborator who already exists joins its programs without
 * review. Signing up again for a program someone is already in is not an
 * error. They stay in it, and the form holds them there beside whatever
 * held them before.
 *
 * Every program goes through the membership ledger, held by the form. A
 * collaborator who already exists and joins at signup is announced as
 * joined once, with the form as cause, for everything the signup added:
 * its programs, and the distributors and groups the listeners of
 * {@see CollaboratorSubmissionComplete} add.
 *
 * Someone who was only invited signs up as if they were new: the signup
 * fills in the invited record.
 *
 * A collaborator who already exists and signs up through Siren's own form
 * joins nothing yet. They confirm the request from their email first, and
 * the approval that follows adds the programs, so the form's choice about
 * reviewing existing collaborators holds, and nobody joins programs just
 * because someone typed their address.
 *
 * A form signup that creates its collaborator `active`, as a Gravity Forms
 * feed or a Ninja Forms action set to make new people active does, approved
 * them on its own with no review. Once its programs are added it raises
 * {@see CollaboratorApprovedOnSignup} (plan check item 10). No rule trigger
 * hears that event, so no notification, notice, email, note or webhook
 * follows it. Siren's own form makes the person `unvalidated` and approves
 * through its confirmation link, so it never raises it, and neither does
 * accepting an invitation, which no form sent.
 */
class CollaboratorSubmissionService
{
    /**
     * @param MembershipLedger $ledger Puts a signup in its programs with the form as cause.
     * @param CollaboratorJoins $joins Announces an existing collaborator's join, once, with the form as cause.
     */
    public function __construct(
        protected EventStrategy         $event,
        protected CollaboratorDatastore $collaborators,
        protected LoggerStrategy        $logger,
        protected MembershipLedger      $ledger,
        protected CollaboratorJoins     $joins
    )
    {

    }

    /**
     * Submit Collaborator Signup Request
     *
     * Handles the event flow for submitting collaborator requests.
     *
     * @param CollaboratorSubmissionReceived $event
     * @return CollaboratorSubmissionResult|null What the sign-up did, or null when it could not be recorded.
     */
    public function submitCollaboratorRequest(CollaboratorSubmissionReceived $event): ?CollaboratorSubmissionResult
    {
        // Read before the listeners hear the sign-up: Siren's own form holds a
        // new collaborator unvalidated until they confirm.
        $statusOnSignup = (string) $event->collaboratorBuilder->getStatus();

        $this->event->broadcast($event);

        $enrolled = [];

        try {
            [$collaborator, $created] = $this->getOrCreateCollaborator($event);
            $held = new CollaboratorSubmissionComplete($collaborator, $event->submissionBuilder, $event->source, $created);

            // Someone who already exists and signs up through Siren's own
            // form confirms the request first, and the approval adds the
            // programs. Anyone else joins them now.
            $programIds = $held->joinsAtSignup() ? $event->submissionBuilder->programIds : [];

            // What an existing collaborator is in before the signup adds
            // anything, so the join names everything it added.
            $before = !$created && $held->joinsAtSignup() ? $this->joins->snapshot($collaborator->getId()) : null;

            foreach ($programIds as $programId) {
                // A program they are in already, such as one that runs on
                // every store and that they joined through another one, gets
                // the form's hold beside the holds there.
                $change = $this->ledger->add(MembershipPlace::program((int) $programId), [$collaborator->getId()], MembershipCause::form());

                if ($change->outcomeOf($collaborator->getId()) === MembershipOutcome::Added) {
                    $enrolled[] = (int) $programId;
                }
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }

        // The programs it added them to.
        $complete = new CollaboratorSubmissionComplete($collaborator, $event->submissionBuilder, $event->source, $created, $enrolled);
        $this->event->broadcast($complete);

        $this->announceJoined($before);
        $this->announceApprovedOnSignup($collaborator, $created, $event->submissionBuilder->programIds, $event->source);

        return new CollaboratorSubmissionResult($collaborator, $created, $statusOnSignup, $event->submissionBuilder, $enrolled);
    }

    /**
     * Announces once, with the form as cause, what an existing collaborator
     * joined since the snapshot: the programs, and the distributors and
     * groups the listeners added. Nothing for a collaborator this signup
     * created, who took no snapshot.
     */
    protected function announceJoined(?CollaboratorMemberships $before): void
    {
        if ($before === null) {
            return;
        }

        $this->joins->announceSince($before, MembershipCause::form());
    }

    /**
     * Raises {@see CollaboratorApprovedOnSignup} for a collaborator this
     * form signup created `active`. Accepting an invitation is no form
     * signup, so it raises nothing, even for an address with no invited
     * record.
     *
     * @param array<int|string> $programIds The form's programs.
     */
    protected function announceApprovedOnSignup(Collaborator $collaborator, bool $created, array $programIds, string $source): void
    {
        if (!$created || $source === CollaboratorSubmissionComplete::INVITATION || (string) $collaborator->getStatus() !== 'active') {
            return;
        }

        $this->event->broadcast(new CollaboratorApprovedOnSignup(
            $collaborator,
            array_values(array_map('intval', $programIds)),
            $source
        ));
    }

    /**
     * @param CollaboratorSubmissionReceived $event
     * @return array{0: Collaborator, 1: bool} The collaborator, and whether this sign-up created them.
     * @throws DatastoreErrorException
     */
    protected function getOrCreateCollaborator(CollaboratorSubmissionReceived $event): array
    {
        try {
            /** @var Collaborator $collaborator */
            $collaborator = $this->collaborators->create($event->collaboratorBuilder->build());

            return [$collaborator, true];
        } catch(DuplicateEntryException $e){
            /** @var Collaborator $collaborator */
            $collaborator = $this->collaborators->findBy('email', $event->collaboratorBuilder->getEmail());

            // Someone who was only invited signs up as if new: the signup
            // fills in their record and sets the status it chose.
            if ($collaborator->getStatus() === Collaborator::INVITED) {
                return [$this->signUpInvited($collaborator, $event), true];
            }

            return [$collaborator, false];
        }
    }

    /**
     * Writes the signup over an invited record, which held only the address.
     *
     * @throws DatastoreErrorException
     */
    protected function signUpInvited(Collaborator $invited, CollaboratorSubmissionReceived $event): Collaborator
    {
        $changes = array_diff_key($event->collaboratorBuilder->build(), ['email' => true]);

        if (($changes['status'] ?? Collaborator::INVITED) === Collaborator::INVITED) {
            $changes['status'] = 'pending';
        }

        try {
            $this->collaborators->update($invited->getId(), $changes);
            /** @var Collaborator $collaborator */
            $collaborator = $this->collaborators->find($invited->getId());

            return $collaborator;
        } catch (\Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException $e) {
            throw new DatastoreErrorException('The invited collaborator was removed while they signed up.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }
    }
}
