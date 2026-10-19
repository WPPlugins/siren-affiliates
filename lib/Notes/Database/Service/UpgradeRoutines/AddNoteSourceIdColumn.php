<?php

namespace Siren\Notes\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Notes\Database\Service\Datastores\NoteSource\NoteSourcesTable;

/**
 * Backfills the primary-key `id` column on `note_sources` for installations
 * that predate its addition to the table schema.
 *
 * Without this, any write to the junction table blows up with
 * "Unknown column 'notesources.id'" because the IdentifiableDatabase
 * datastore handler issues a `WHERE id IN (...)` on insert to reload
 * the created row.
 */
class AddNoteSourceIdColumn implements UpgradeRoutine
{
    protected NoteSourcesTable $table;
    protected TableUpdateStrategy $strategy;

    public function __construct(NoteSourcesTable $table, TableUpdateStrategy $strategy)
    {
        $this->table = $table;
        $this->strategy = $strategy;
    }

    public static function getTargetVersion(): string
    {
        return '3.1.0';
    }

    public function up(): void
    {
        try {
            $this->strategy->syncColumns($this->table);
        } catch (DatastoreErrorException $e) {
            // Table may not exist yet (fresh install); CREATE TABLE will pick up the id column.
        }
    }
}
