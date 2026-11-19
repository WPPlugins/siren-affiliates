<?php

namespace Siren\Programs\Core\Datastores\Program;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionContextProvider;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionHandler;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Core\Services\DeletionGuardService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Programs\Core\Events\ProgramDeleted;
use Siren\Programs\Core\Interfaces\ProgramNotYetLiveMark;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastoreHandler;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore as BaseProgramDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramJunctionContextProvider;
use Siren\Collaborators\Core\Datastores\Junction\CollaboratorsProgramsJunctionDataHandler;

class ProgramDatastore implements BaseProgramDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;
    protected JunctionHandler $junctionHandler;
    protected JunctionContextProvider $contextProvider;
    protected CollaboratorsProgramsDatastore $collaboratorsPrograms;
    protected EventStrategy $events;
    protected DeletionGuardService $deletionGuard;
    protected ?ProgramNotYetLiveMark $notYetLiveMark;

    public function __construct(
        ProgramDatastoreHandler        $datastoreHandler,
        CollaboratorsProgramsJunctionDataHandler   $junctionHandler,
        ProgramJunctionContextProvider $contextProvider,
        CollaboratorsProgramsDatastore $collaboratorsPrograms,
        EventStrategy $events,
        DeletionGuardService $deletionGuard,
        ?ProgramNotYetLiveMark $notYetLiveMark = null
    )
    {
        $this->notYetLiveMark = $notYetLiveMark;
        $this->events = $events;
        $this->deletionGuard = $deletionGuard;
        $this->datastoreHandler = $datastoreHandler;
        $this->junctionHandler = $junctionHandler;
        $this->contextProvider = $contextProvider;
        $this->collaboratorsPrograms = $collaboratorsPrograms;
    }

    /**
     * Deletes a program and its junction table entries.
     *
     * Removes collaborator-program associations before deleting the program
     * to satisfy foreign key constraints on the junction table.
     *
     * Before the row goes, it reads whether the program ever went live from
     * ProgramNotYetLiveMark, taken as a constructor dependency, and passes it
     * to ProgramDeleted as `wentLive`: false when the program holds the mark.
     * A mark it can't read is logged with the program id, and the event says
     * true, so integrations still hear of the deletion.
     *
     * @param int $id The program ID to delete.
     * @return void
     * @throws DeletionBlockedException When rewards from the program are still owed.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public function delete($id): void
    {
        // Refuse while rewards from this program are still owed. Every caller
        // goes through here, so no route can skip the check.
        $this->deletionGuard->assertDeletable(Program::class, (int) $id, 'program');

        $this->collaboratorsPrograms->deleteWhere([
            ['column' => 'programId', 'operator' => '=', 'value' => $id]
        ]);

        // The name goes with the row, and the deletion note needs it.
        $name = $this->nameOf($id);

        // So does the mark, and it must be read before the row goes.
        $wentLive = $this->wentLive((int) $id);

        $this->datastoreHandler->delete($id);

        // Broadcast post-delete so the domains that keep rows keyed by this
        // program can remove them without this datastore knowing about them.
        $this->events->broadcast(new ProgramDeleted((int) $id, $name, $wentLive));
    }

    /**
     * @inheritDoc
     */
    public function getCollaboratorPrograms(int $collaboratorId, int $limit = 10, int $offset = 0): array
    {
        return $this->junctionHandler->getModelsFromResource($this->contextProvider->getResource(), $collaboratorId, $limit, $offset);
    }

    /**
     * @inheritDoc
     */
    public function getCollaboratorCount(int $programId): int
    {
        return $this->junctionHandler->getCountFromResource($this->contextProvider->getResource(), $programId);
    }

    /**
     * The name of a record about to be deleted, or an empty string when it
     * cannot be read. A name that cannot be read never stops the delete.
     *
     * @param int|string $id
     */
    private function nameOf($id): string
    {
        try {
            /** @var Program $record */
            $record = $this->find($id);

            return trim((string) $record->getName());
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Whether the program ever went live. A program holding the `notYetLive`
     * mark never did. When the mark can't be read, or no reader is wired, the
     * answer is true, so integrations still hear of the deletion. The reader
     * logs a failed read with the program id.
     */
    private function wentLive(int $id): bool
    {
        if ($this->notYetLiveMark === null) {
            return true;
        }

        try {
            return !$this->notYetLiveMark->isMarkedNotYetLive($id);
        } catch (DatastoreErrorException $e) {
            // The reader (ProgramGoLiveRecord) has already logged this failed read with the program id.
            return true;
        }
    }
}
