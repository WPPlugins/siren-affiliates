<?php

namespace Siren\Engagements\Core\Datastores\Engagement\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface EngagementDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasCounts
{
}