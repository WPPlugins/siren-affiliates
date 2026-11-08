<?php

namespace Siren\Notes\Core\Datastores\NoteSource;

use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Notes\Core\Datastores\NoteSource\Interfaces\NoteSourceDatastore as NoteSourceDatastoreInterface;
use Siren\Notes\Core\Datastores\NoteSource\Interfaces\NoteSourceDatastoreHandler;
use Siren\Notes\Core\Models\NoteSource;

class NoteSourceDatastore implements NoteSourceDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;

    protected NoteSourceDatastoreHandler $datastoreHandler;

    public function __construct(
        NoteSourceDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    /**
     * Get all sources for a note.
     *
     * @param int $noteId
     * @return NoteSource[]
     */
    public function getSourcesForNote(int $noteId): array
    {
        return $this->datastoreHandler->sourcesOfNote($noteId);
    }

    /**
     * Get the sources of many notes in one read, each note's links in the
     * order they were written. A note that links more than one member is
     * about the first one: the reader names that member.
     *
     * @param list<int> $noteIds
     * @return array<int, NoteSource[]>
     */
    public function getSourcesForNotes(array $noteIds): array
    {
        $noteIds = array_values(array_unique(array_map('intval', $noteIds)));

        if ($noteIds === []) {
            return [];
        }

        $grouped = [];

        /** @var NoteSource $source */
        foreach ($this->datastoreHandler->sourcesOfNotes($noteIds) as $source) {
            $grouped[$source->getNoteId()][] = $source;
        }

        return $grouped;
    }

    /**
     * Retrieves all note IDs associated with a specific source entity.
     *
     * @param int $sourceId The unique identifier of the source entity.
     * @param string $sourceType The type of the source entity.
     * @return array An array of note IDs linked to the specified source, or an empty array if none found or if an error occurs.
     */
    public function getNoteIdsFromSource(int $sourceId, string $sourceType): array
    {
        try {
            return $this->datastoreHandler->noteIdsWhere([
                ['column' => 'sourceId', 'operator' => '=', 'value' => $sourceId],
                ['column' => 'sourceType', 'operator' => '=', 'value' => $sourceType]
            ]);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Retrieves all note IDs linked to any of the given source entities.
     *
     * Used by the search path to resolve "which collaborators matched my
     * query → which notes point at those collaborators" in a single junction
     * lookup.
     *
     * @param int[]  $sourceIds
     * @param string $sourceType
     * @return int[]
     */
    public function getNoteIdsForSources(array $sourceIds, string $sourceType): array
    {
        if (empty($sourceIds)) {
            return [];
        }

        try {
            return $this->datastoreHandler->noteIdsWhere([
                ['column' => 'sourceType', 'operator' => '=', 'value' => $sourceType],
                ['column' => 'sourceId', 'operator' => 'IN', 'value' => array_values(array_unique($sourceIds))],
            ]);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Every note id that has at least one source of the given type — the
     * "zoomed out" activity view. The junction table was designed so the
     * same query powers both per-record and type-wide feeds without
     * refactoring the data model.
     *
     * @return int[]
     */
    public function getNoteIdsForType(string $sourceType): array
    {
        try {
            return $this->datastoreHandler->noteIdsWhere([
                ['column' => 'sourceType', 'operator' => '=', 'value' => $sourceType],
            ]);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Every note id that has at least one source of any of the given types,
     * for a zoomed-out feed that lists notes of more than its own type.
     *
     * @param string[] $sourceTypes
     * @return int[]
     */
    public function getNoteIdsForTypes(array $sourceTypes): array
    {
        $sourceTypes = array_values(array_unique($sourceTypes));

        if (count($sourceTypes) <= 1) {
            return $sourceTypes === [] ? [] : $this->getNoteIdsForType($sourceTypes[0]);
        }

        try {
            return $this->datastoreHandler->noteIdsWhere([
                ['column' => 'sourceType', 'operator' => 'IN', 'value' => $sourceTypes],
            ]);
        } catch (\Exception $e) {
            return [];
        }
    }
}