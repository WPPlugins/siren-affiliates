<?php

namespace Siren\Notes\Core\Facades;

use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Models\Adapters\NoteAdapter;
use Siren\Notes\Core\Models\Note;

/**
 * Facade for NoteDatastore.
 *
 * Provides a public static interface to the Note datastore for managing
 * notes (text annotations or comments attached to various entities in Siren
 * such as collaborators, conversions, obligations, etc.).
 *
 * @method static NoteDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(int $id, array $args) Updates a note record
 * @method static array getDataFromModel(Note $model) Converts model to array
 * @method static Note buildModelFromArray(array $data) Builds model from array
 * @method static Note getById(int $id) Gets note by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Note[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Notes\Core\Facades
 */
class Notes extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return NoteAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return NoteDatastore::class;
    }

    /**
     * Get notes for a source.
     *
     * @param int $sourceId The ID of the source entity
     * @param string $sourceType The type of source (e.g., 'collaborator', 'conversion', 'obligation')
     * @return Note[] Array of notes attached to the specified source
     */
    public static function getNotesForSource(int $sourceId, string $sourceType): array
    {
        return static::instance()->getContainedInstance()->getNotesForSource($sourceId, $sourceType);
    }

    /**
     * Create a new note.
     *
     * @param array $attributes Associative array of note attributes
     * @return Note The created note model
     */
    public static function create(array $attributes): Note
    {
        return static::instance()->getContainedInstance()->create($attributes);
    }
}