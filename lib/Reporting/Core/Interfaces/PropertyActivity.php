<?php

namespace Siren\Reporting\Core\Interfaces;

use DateTimeImmutable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Sales and visits recorded on each store, read for the connection health
 * scan. Test sales do not count.
 */
interface PropertyActivity
{
    /**
     * When each store last recorded a sale or a visit. A store with neither
     * is left out.
     *
     * @param list<int> $propertyIds
     * @return array<int, DateTimeImmutable> By Property.
     * @throws DatastoreErrorException
     */
    public function latest(array $propertyIds): array;

}
