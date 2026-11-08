<?php

namespace Siren\Notes\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Notes\Core\Events\NoteRecordLookupRegistryInitiated;
use Siren\Notes\Core\Registries\NoteRecordLookupRegistry;
use Siren\Notes\Core\Support\NoteSourceTypes;

/**
 * Which datastore answers "does this record exist here?" for each record type
 * a handwritten note can name. It fills the registry on first use.
 */
class NoteRecordLookups
{
    private bool $initialised = false;

    public function __construct(
        protected NoteRecordLookupRegistry $registry,
        protected EventStrategy $events
    ) {
    }

    /**
     * The datastore of a type's records, or null when a note cannot name the
     * type: either no feed reads it, or no module registered a lookup for it.
     */
    public function datastoreFor(string $sourceType): ?DatastoreHasPrimaryKey
    {
        if (!in_array($sourceType, NoteSourceTypes::FEEDS, true)) {
            return null;
        }

        if (!$this->initialised) {
            $this->initialised = true;
            $this->events->broadcast(new NoteRecordLookupRegistryInitiated($this->registry));
        }

        return $this->registry->get($sourceType);
    }
}
