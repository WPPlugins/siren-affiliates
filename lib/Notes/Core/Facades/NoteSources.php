<?php

namespace Siren\Notes\Core\Facades;

use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Notes\Core\Datastores\NoteSource\Interfaces\NoteSourceDatastore;
use Siren\Notes\Core\Models\Adapters\NoteSourceAdapter;
use Siren\Notes\Core\Models\NoteSource;

/**
 * Facade for NoteSourceDatastore.
 *
 * Provides a public static interface to the NoteSource datastore for managing
 * note-to-source relationships (tracking which entities a note is attached to,
 * since notes can be associated with multiple sources).
 *
 * @method static NoteSourceDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a note source record
 * @method static void create(array $args) Creates a new note source record
 * @method static array getDataFromModel(NoteSource $model) Converts model to array
 * @method static NoteSource buildModelFromArray(array $data) Builds model from array
 * @method static NoteSource getById(int $id) Gets note source by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static NoteSource[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Notes\Core\Facades
 */
class NoteSources extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return NoteSourceAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return NoteSourceDatastore::class;
    }

    /**
     * Get sources for a note.
     *
     * @param int $noteId The ID of the note
     * @return NoteSource[] Array of source records indicating what entities this note is attached to
     */
    public static function getSourcesForNote(int $noteId): array
    {
        return static::instance()->getContainedInstance()->getSourcesForNote($noteId);
    }
}