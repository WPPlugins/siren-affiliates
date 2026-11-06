<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionReceived;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorSubmissionResult;

/**
 * Records a sign-up from any form: Siren's own registration form, Gravity
 * Forms, Ninja Forms, Siren Cloud's application page, or a connected site's
 * form that Siren Cloud records.
 *
 * The form decides whether a new collaborator starts active or pending, and
 * whether a collaborator who already exists joins its programs without
 * review. Signing up again for a program someone is already in is not an
 * error. They stay in it.
 *
 * Someone who was only invited signs up as if they were new: the signup
 * fills in the invited record.
 *
 * A collaborator who already exists and signs up through Siren's own form
 * joins nothing yet. They confirm the request from their email first, and
 * the approval that follows adds the programs, so the form's choice about
 * reviewing existing collaborators holds, and nobody joins programs just
 * because someone typed their address.
 */
class CollaboratorSubmissionService
{
    public function __construct(
        protected EventStrategy         $event,
        protected CollaboratorDatastore $collaborators,
        protected LoggerStrategy        $logger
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

            foreach($programIds as $programId){
                try {
                    $this->collaborators->addCollaboratorToProgram($collaborator->getId(), $programId);
                    $enrolled[] = (int) $programId;
                } catch (DuplicateEntryException $e) {
                    // Already in it, such as a program that runs on every
                    // store and that they joined through another one.
                }
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }

        // The programs it added them to, so an existing collaborator's are
        // announced as joined.
        $complete = new CollaboratorSubmissionComplete($collaborator, $event->submissionBuilder, $event->source, $created, $enrolled);
        $this->event->broadcast($complete);

        return new CollaboratorSubmissionResult($collaborator, $created, $statusOnSignup, $event->submissionBuilder, $enrolled);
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
            throw new DatastoreErrorException('The invited collaborator was removed while they signed up.', 0, $e);
        }
    }
}
