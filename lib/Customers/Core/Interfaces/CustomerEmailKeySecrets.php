<?php

namespace Siren\Customers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * The one way to read a customer email key's secret, for handing it to the
 * org's own connected sites.
 *
 * A {@see \Siren\Customers\Core\Models\CustomerEmailKey} never gives its
 * secret back, so nothing that holds a key can print it by mistake. Only the
 * route that delivers the key to a site reads it here.
 */
interface CustomerEmailKeySecrets
{
    /**
     * The secret of a stored key, or null when there is no such key.
     *
     * @throws DatastoreErrorException
     */
    public function secretOf(string $keyId): ?string;
}
