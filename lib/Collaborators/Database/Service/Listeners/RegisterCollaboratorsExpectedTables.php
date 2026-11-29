<?php

namespace Siren\Collaborators\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Collaborators\Database\Service\Datastores\Collaborator\CollaboratorsTable;
use Siren\Collaborators\Database\Service\Datastores\CollaboratorsPrograms\CollaboratorsProgramsTable;
use Siren\Collaborators\Database\Service\Datastores\CollaboratorAliases\CollaboratorAliasesTable;
use Siren\Collaborators\Database\Service\Datastores\CollaboratorFields\CollaboratorFieldsTable;
use Siren\Collaborators\Database\Service\Datastores\MembershipHold\MembershipHoldsTable;

/**
 * Contributes Collaborators tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterCollaboratorsExpectedTables implements CanHandle
{
    public function __construct(
        protected CollaboratorsTable $collaboratorsTable,
        protected CollaboratorsProgramsTable $collaboratorsProgramsTable,
        protected CollaboratorAliasesTable $collaboratorAliasesTable,
        protected ?CollaboratorFieldsTable $collaboratorFieldsTable = null,
        protected ?MembershipHoldsTable $membershipHoldsTable = null,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->collaboratorsTable);
        $event->addTable($this->collaboratorsProgramsTable);
        $event->addTable($this->collaboratorAliasesTable);

        if ($this->collaboratorFieldsTable !== null) {
            $event->addTable($this->collaboratorFieldsTable);
        }

        if ($this->membershipHoldsTable !== null) {
            $event->addTable($this->membershipHoldsTable);
        }
    }
}
