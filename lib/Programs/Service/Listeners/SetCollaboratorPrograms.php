<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Collaborators\Core\Services\MembershipLedger;
use Siren\Programs\Core\Datastores\Program\ProgramDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Models\Program;
use Siren\Validations\Core\Events\TokenActionSubmitted;

/**
 * @extends CanHandle<TokenActionSubmitted>
 */
class SetCollaboratorPrograms implements CanHandle
{
    protected CollaboratorDatastore $collaborators;
    protected LoggerStrategy $logger;
    protected ProgramDatastore $programs;
    protected MembershipLedger $ledger;

    public function __construct(ProgramDatastore $programs, CollaboratorDatastore $collaborators, LoggerStrategy $logger, MembershipLedger $ledger)
    {
        $this->logger = $logger;
        $this->collaborators = $collaborators;
        $this->programs = $programs;
        $this->ledger = $ledger;
    }

    /**
     * Handles token action events for approving and adding collaborators to programs.
     *
     * Processes "approve-collaborator-programs" and "approve-new-collaborator" actions by putting the
     * collaborator in each program named through the ledger, held by the form. Every program named goes
     * to the ledger whether or not they are in it already, so a program someone else holds them in, such
     * as an enroller, gets the form's own hold beside it and nothing else changes there.
     *
     * A failed write, of a row or of its history, sets the event's status to 500 and is logged.
     *
     * @param Event $event The TokenActionSubmitted event containing action, sub (collaborator ID), and programs array
     * @return void
     */
    public function handle(Event $event): void
    {
        $payload = $event->getPayload();

        try {
            if (Arr::get($payload, 'action') === 'approve-collaborator-programs' || Arr::get($payload, 'action') === 'approve-new-collaborator') {

                /**
                 * @var Program[] $programs
                 */
                $programs = $this->programs->findMultiple(Arr::cast(Arr::get($payload, 'programs', []), 'integer'));

                try {
                    /**
                     * @var Collaborator $collaborator
                     */
                    $collaborator = $this->collaborators->find((int)Arr::get($payload, 'sub', ''));
                } catch (RecordNotFoundException $exception) {
                    $event->setStatus(500);
                    return;
                }

                foreach ($programs as $program) {
                    $this->ledger->add(MembershipPlace::program($program->getId()), [$collaborator->getId()], MembershipCause::form());
                }
            }
        } catch (DatastoreErrorException $exception) {
            $event->setStatus(500);
            $this->logger->logException($exception);
        }
    }
}
