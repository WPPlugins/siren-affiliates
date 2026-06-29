<?php

namespace Siren\Opportunities\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

interface ActiveTriggerTypesDatastore
{
    /**
     * Gets a list of active trigger types.
     *
     * @return array
     */
    public function getActiveTriggerTypes(): array;

    /**
     * @param array $array
     * @return void
     * @throws DatastoreErrorException
     */
    public function setActiveTriggerTypes(array $array): void;
}