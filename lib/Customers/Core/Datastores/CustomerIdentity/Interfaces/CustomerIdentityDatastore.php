<?php

namespace Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Siren's customer identity records.
 *
 * @see \Siren\Customers\Core\Models\CustomerIdentity
 */
interface CustomerIdentityDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * What the current org's stores' live identities say about whether their
     * customer holds an account at the store, counted for each store in two
     * reads however many stores there are. The facts are the ones a store's
     * sale states on the identity (see {@see \Siren\Customers\Core\Models\CustomerIdentity::holdsAccount()}).
     *
     * For each of the given stores:
     *
     * - `holds`: identities whose customer holds an account.
     * - `guests`: identities whose store said the customer holds none.
     * - `unknown`: identities whose store said nothing about it.
     * - `unknownNamed`: of those, the ones that carry the store's id for the
     *   customer.
     *
     * A store with no live identity is left out. Deleted identities count
     * for nothing.
     *
     * @param list<int> $propertyIds
     * @return array<int, array{holds: int, guests: int, unknown: int, unknownNamed: int}> By Property.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public function accountFactCountsByStore(array $propertyIds): array;
}
