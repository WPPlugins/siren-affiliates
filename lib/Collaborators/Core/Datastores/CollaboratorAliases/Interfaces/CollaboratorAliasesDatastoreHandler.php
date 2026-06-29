<?php

namespace Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface CollaboratorAliasesDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasCounts
{
}