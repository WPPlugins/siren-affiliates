<?php

namespace Siren\Notes\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Notes\Core\Datastores\NoteSource\Interfaces\NoteSourceDatastoreHandler;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastoreHandler;
use Siren\Notes\Core\Datastores\NoteVersion\Interfaces\NoteVersionDatastoreHandler;
use Siren\Notes\Database\Service\Datastores\NoteVersion\NoteVersionsDatabaseDatastoreHandler;
use Siren\Notes\Database\Service\Datastores\NoteSource\NoteSourcesDatabaseDatastoreHandler;
use Siren\Notes\Database\Service\Datastores\Note\NoteDatabaseDatastoreHandler;
use Siren\Notes\Database\Service\Listeners\RegisterNotesExpectedTables;
use Siren\Notes\Database\Service\UpgradeRoutines\AddHandwrittenNoteColumns;
use Siren\Notes\Database\Service\UpgradeRoutines\AddNoteSourceIdColumn;
use Siren\Notes\Database\Service\UpgradeRoutines\InstallNoteService;
use Siren\Notes\Database\Service\UpgradeRoutines\RemoveStoredMemberAddresses;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Notes stored in its own tables: the Service half of its database
 * storage.
 */
final class Initializer implements HasClassDefinitions, HasListeners, HasUpdates
{
    public function getClassDefinitions(): array
    {
        return [
            NoteDatabaseDatastoreHandler::class => NoteDatastoreHandler::class,
            NoteSourcesDatabaseDatastoreHandler::class => NoteSourceDatastoreHandler::class,
            NoteVersionsDatabaseDatastoreHandler::class => NoteVersionDatastoreHandler::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterNotesExpectedTables::class,
            ],
        ];
    }

    public function getRoutines(): array
    {
        return [
            InstallNoteService::class,
            AddNoteSourceIdColumn::class,
            AddHandwrittenNoteColumns::class,
            RemoveStoredMemberAddresses::class,
        ];
    }
}
