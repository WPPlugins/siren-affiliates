<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Exceptions\MembershipWriteInterrupted;
use Siren\Collaborators\Core\Interfaces\MembershipKind;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipPlace;

/**
 * Programs as a kind of place, through the collaborators-programs junction.
 *
 * rowsOf reads the program's rows for the ids in one query and answers an
 * empty array for each member, because program rows carry nothing but the
 * two ids. addMembers checks the program and the collaborators, reads who
 * is there already, and writes the rest through
 * `CollaboratorsProgramsDatastore::bindManyCollaboratorIds()`, one insert
 * per 500 rows. It then reads again, to answer only the rows the write
 * made, or, when the write failed, to name the rows it made before the
 * failure. A write that reports it wrote no row answers no one added,
 * since another request wrote them first, and makes no second read.
 * removeMembers checks the program, reads which of
 * the collaborators are members, and deletes those through
 * `CollaboratorsProgramsDatastore::unbindManyCollaboratorIds()`. It raises
 * no event.
 * Callers announce through CollaboratorJoins and CollaboratorLeaves.
 */
class ProgramMembershipKind implements MembershipKind
{
    public function __construct(
        protected \Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore $programs,
        protected \Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore $places,
        protected \Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore $collaborators,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getId(): string
    {
        return MembershipPlace::PROGRAM;
    }

    /** @inheritDoc */
    public function rowsOf(int $placeId, array $collaboratorIds): array
    {
        $this->places->find($placeId);

        $rows = [];
        foreach ($this->membersAmong($placeId, $collaboratorIds) as $collaboratorId) {
            $rows[$collaboratorId] = [];
        }

        return $rows;
    }

    /** @inheritDoc */
    public function addMembers(int $placeId, array $collaboratorIds, MembershipCause $cause, array $rows = []): array
    {
        $this->places->find($placeId);
        $collaboratorIds = self::distinct($collaboratorIds);
        $this->assertCollaboratorsExist($collaboratorIds);

        $toWrite = array_values(array_diff($collaboratorIds, $this->membersAmong($placeId, $collaboratorIds)));

        if ($toWrite === []) {
            return [];
        }

        try {
            $wrote = $this->programs->bindManyCollaboratorIds($placeId, ...$toWrite);
        } catch (DatastoreErrorException $e) {
            $written = $this->writtenAfterFailure($placeId, $toWrite, $e);

            if ($written === []) {
                throw $e;
            }

            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
            /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured data returned as JSON, never echoed as HTML. */ throw new MembershipWriteInterrupted($written, $e);
        }

        // A write that wrote no row lost the race to another request, which
        // wrote every row first, so this call added nobody.
        if ($wrote === 0) {
            return [];
        }

        return $this->writtenAfterSuccess($placeId, $toWrite);
    }

    /** @inheritDoc */
    public function removeMembers(int $placeId, array $collaboratorIds, MembershipCause $cause): array
    {
        $this->places->find($placeId);
        $members = $this->membersAmong($placeId, $collaboratorIds);

        if ($members !== []) {
            $this->programs->unbindManyCollaboratorIds($placeId, ...$members);
        }

        return $members;
    }

    /** @inheritDoc */
    public function deleteRowsAtMissingPlace(int $placeId, array $collaboratorIds): int
    {
        $members = $this->membersAmong($placeId, $collaboratorIds);

        if ($members !== []) {
            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
            $this->programs->deleteWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $placeId],
                ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => $members],
            ]);
        }

        return count($members);
    }

    /** @inheritDoc */
    public function placeIdsOf(int $collaboratorId): array
    {
        $this->collaborators->find($collaboratorId);

        $programIds = [];
        foreach ($this->programs->andWhere([['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId]]) as $row) {
            /** @var CollaboratorsPrograms $row */
            $programIds[] = $row->getProgramId();
        }

        return $programIds;
    }

    /**
     * Which of these collaborators have a row at the program in the caller's
     * organization, read in one query, in the order given. The read is the
     * junction's read for a write, so on a connected site a read Siren Cloud
     * refuses or does not answer throws, and a removal never deletes from an
     * empty answer it could not trust.
     *
     * @param list<int> $collaboratorIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function membersAmong(int $programId, array $collaboratorIds): array
    {
        $collaboratorIds = self::distinct($collaboratorIds);

        if ($collaboratorIds === []) {
            return [];
        }

        return $this->programs->collaboratorIdsInProgramForWrite($programId, $collaboratorIds);
    }

    /**
     * Which of the collaborators the list write wrote, read again, in the
     * order given. The write skips a row a duplicate key refuses, however the
     * database reports it, and says nothing of it, so the read is what tells
     * a row written from one the database refused.
     *
     * When that read fails, the write reported no failure, so every
     * collaborator it was given counts as written.
     *
     * @param list<int> $collaboratorIds
     * @return list<int>
     */
    protected function writtenAfterSuccess(int $programId, array $collaboratorIds): array
    {
        try {
            return $this->membersAmong($programId, $collaboratorIds);
        } catch (DatastoreErrorException $e) {
            return $collaboratorIds;
        }
    }

    /**
     * Which of the collaborators the failed list write had written, read
     * again, in the order given. They were not there before the write, so
     * each one found now is a row the write made.
     *
     * When that read fails as well, nobody can be named. Its failure is
     * logged at error, and the write's own failure is what the caller is
     * told, so the ledger ends every hold the call opened, as for a write
     * that wrote nothing.
     *
     * @param list<int> $collaboratorIds
     * @return list<int>
     * @throws DatastoreErrorException The write's failure, when the read fails.
     */
    protected function writtenAfterFailure(int $programId, array $collaboratorIds, DatastoreErrorException $failure): array
    {
        try {
            return $this->membersAmong($programId, $collaboratorIds);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException(
                $e,
                'After a program membership write failed, the rows it wrote could not be read, so none of them is named.',
                ['placeType' => MembershipPlace::PROGRAM, 'placeId' => $programId, 'collaboratorIds' => $collaboratorIds],
                LoggerLevel::Error
            );

            throw $failure;
        }
    }

    /**
     * Refuses the list unless every collaborator exists in the caller's
     * organization, before anything is written.
     *
     * @param list<int> $collaboratorIds
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    protected function assertCollaboratorsExist(array $collaboratorIds): void
    {
        if ($collaboratorIds === []) {
            return;
        }

        if (count($this->collaborators->findMultiple($collaboratorIds)) !== count($collaboratorIds)) {
            throw new RecordNotFoundException('A collaborator to add to the program does not exist.');
        }
    }

    /**
     * @param array<int|string> $ids
     * @return list<int>
     */
    private static function distinct(array $ids): array
    {
        return array_values(array_unique(array_map('intval', $ids)));
    }
}
