<?php

namespace Siren\Notes\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Notes\Database\Service\Datastores\Note\NotesTable;

/**
 * Adds the `body` and `editedDate` columns to a `notes` table that was created
 * before handwritten notes.
 *
 * A fresh install gets both from CREATE TABLE. Siren Cloud syncs every table's
 * columns on each boot, so it needs nothing from here. This routine is for a
 * WordPress install upgrading across the version that introduced them, since
 * writing a handwritten note fails on a table without them.
 *
 * @see \Siren\Notes\Core\Support\HandwrittenNote
 */
class AddHandwrittenNoteColumns implements UpgradeRoutine
{
    public function __construct(
        // The column sync works on the table definition itself.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected NotesTable $table,
        protected TableUpdateStrategy $strategy
    ) {
    }

    /**
     * The first release with handwritten notes. A routine runs only when its
     * target is after the stored version, and 3.6.267 shipped without this
     * one, so a target at or below 3.6.267 never runs on a store already on it.
     */
    public static function getTargetVersion(): string
    {
        return '3.6.268';
    }

    public function up(): void
    {
        try {
            $this->strategy->syncColumns($this->table);
        } catch (DatastoreErrorException $e) {
            // The table may not exist yet (fresh install). CREATE TABLE will
            // pick both columns up from the definition.
        }
    }
}
