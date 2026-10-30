<?php

namespace Siren\Customers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastore;
use Siren\Customers\Core\Models\CustomerIdentity;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;
use Siren\StoreRecords\Core\Support\Rows;

/**
 * Whether the member asking can act on a customer.
 *
 * A member who reaches every Property reaches every customer. A member
 * limited to some Properties reaches a customer only when every one of its
 * live identities is at a store they reach, so one store's staff never
 * changes what another store sees.
 */
class CustomerReach
{
    public function __construct(
        protected CustomerIdentityDatastore $identities,
        protected ReachableProperties $reachable
    ) {
    }

    /**
     * @throws DatastoreErrorException
     */
    public function reaches(int $customerId): bool
    {
        $reachable = $this->reachable->getReachablePropertyIds();

        if ($reachable === null) {
            return true;
        }

        $stores = $this->storesOf($customerId);

        return $stores !== [] && array_diff($stores, $reachable) === [];
    }

    /**
     * The Properties a customer's live identities belong to.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function storesOf(int $customerId): array
    {
        $identities = Rows::of($this->identities->andWhere([
            ['column' => 'customerId', 'operator' => '=', 'value' => $customerId],
            ['column' => 'deleted', 'operator' => '=', 'value' => 0],
        ]), CustomerIdentity::class);

        return array_values(array_unique(array_map(static fn (CustomerIdentity $identity): int => $identity->getPropertyId(), $identities)));
    }
}
