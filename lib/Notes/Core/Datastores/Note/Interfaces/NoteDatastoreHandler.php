<?php

namespace Siren\Notes\Core\Datastores\Note\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;

interface NoteDatastoreHandler extends Datastore, DatastoreHasPrimaryKey
{
}