<?php

namespace Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Collaborators\Core\Models\Alias;

interface CollaboratorAliasesDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts
{
    /**
     * Fetches a single alias based on the provided code.
     *
     * Multiple people can have been historically associated with an alias, so this method returns the most-recent
     * person who has declared it. The date parameter can be used to determine who went by this alias at that time in
     * history.
     *
     * @param string $code The alias code to look up.
     * @param string $type The alias type, eg: tracking, coupon
     * @param ?DateTime $before Fetches the user of this alias before a specified date.
     * @return Alias
     * @throws RecordNotFoundException
     */
    public function getAliasByCode(string $code, string $type, ?DateTime $before = null): Alias;

    /**
     * Fetches a single alias based on the provided collaborator ID and type.
     *
     * Multiple aliases can have been historically associated with collaborator, so this method returns the most-recent
     * one. The date parameter can be used to determine who went by this alias at that time in history.
     *
     * @param int $id The collaborator to look up
     * @param string $type The alias type, eg: tracking, coupon
     * @param ?DateTime $before Fetches the user of this alias before a specified date.
     * @return Alias
     * @throws RecordNotFoundException
     */
    public function getAliasForCollaborator(int $id, string $type, ?DateTime $before = null): Alias;
}