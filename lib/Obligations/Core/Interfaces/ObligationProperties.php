<?php

namespace Siren\Obligations\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * The property a set of rewards belongs to, on a platform whose rewards
 * carry one.
 *
 * On Siren Cloud a reward belongs to the property of the store whose sale
 * paid it. WordPress has one store and no properties, so its rewards belong
 * to none.
 *
 * @see \Siren\Obligations\Core\Services\NoObligationProperties WordPress.
 * @see \Siren\Obligations\Database\Service\Datastores\Obligation\ObligationDatabaseDatastoreHandler Siren Cloud, which reads the stamp.
 */
interface ObligationProperties
{
    /**
     * The property every one of the rewards belongs to, or null when they
     * belong to none, or to more than one.
     *
     * @param int[] $obligationIds
     * @throws DatastoreErrorException
     */
    public function sharedBy(array $obligationIds): ?int;
}
