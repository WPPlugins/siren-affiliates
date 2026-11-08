<?php

namespace Siren\Notes\Core\Events;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Registries\NoteRecordLookupRegistry;

/**
 * Broadcast the first time a handwritten note names a record. A module whose
 * records members can name in a note calls {@see addLookup()} for its
 * sourceType.
 *
 * @see \Siren\Notes\Core\Services\HandwrittenNoteService
 */
final class NoteRecordLookupRegistryInitiated implements Event
{
    public function __construct(protected readonly NoteRecordLookupRegistry $registry)
    {
    }

    /**
     * @param DatastoreHasPrimaryKey $datastore A tenant scoped datastore of the type's records.
     */
    public function addLookup(string $sourceType, DatastoreHasPrimaryKey $datastore): void
    {
        $this->registry->set($sourceType, $datastore);
    }

    public static function getId(): string
    {
        return 'note_record_lookup_registry_initiated';
    }
}
