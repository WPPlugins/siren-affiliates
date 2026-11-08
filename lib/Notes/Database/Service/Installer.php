<?php

namespace Siren\Notes\Database\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Notes\Database\Service\Datastores\Note\NotesTable;
use Siren\Notes\Database\Service\Datastores\NoteSource\NoteSourcesTable;
use Siren\Notes\Database\Service\Datastores\NoteVersion\NoteVersionsTable;

class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    /**
     * Loads the Notes service installer by creating required database tables.
     *
     * @return void
     */
    public function load(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return [
            NotesTable::class,
            NoteVersionsTable::class,
            NoteSourcesTable::class,
        ];
    }
}