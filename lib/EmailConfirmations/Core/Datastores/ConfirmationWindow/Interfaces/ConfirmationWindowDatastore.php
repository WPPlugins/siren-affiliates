<?php

namespace Siren\EmailConfirmations\Core\Datastores\ConfirmationWindow\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\EmailConfirmations\Core\Models\ConfirmationWindow;

interface ConfirmationWindowDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * The founder's open window, if there is one.
     *
     * @throws DatastoreErrorException
     */
    public function findForUser(int $userId): ?ConfirmationWindow;

    /**
     * The open window of the organization's founder, if there is one.
     *
     * @throws DatastoreErrorException
     */
    public function findForOrg(int $orgId): ?ConfirmationWindow;

    /**
     * Windows opened at or before the moment, oldest first.
     *
     * @return list<ConfirmationWindow>
     * @throws DatastoreErrorException
     */
    public function openedAtOrBefore(int $moment, int $limit, int $offset = 0): array;
}
