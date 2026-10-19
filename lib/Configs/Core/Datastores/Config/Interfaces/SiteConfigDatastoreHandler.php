<?php

namespace Siren\Configs\Core\Datastores\Config\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

/**
 * The settings that describe the site itself rather than the business, such
 * as its Stripe webhook secret, which stay in the site's own table even when
 * it reads its other records from Siren Cloud.
 *
 * The database storage binds its handler to this as well as to
 * {@see ConfigDatastoreHandler}, so rebinding the latter to Siren Cloud does
 * not move these settings. The same holds for the links that only describe
 * the site ({@see \Siren\Mappings\Core\Datastores\Mapping\Interfaces\SiteMappingDatastore}).
 */
interface SiteConfigDatastoreHandler extends ConfigDatastoreHandler
{
    /**
     * Reads the settings that match the condition groups, as the settings
     * table stores them.
     *
     * @param array<int, mixed> $conditions Condition groups, as where() takes them on every datastore.
     * @param positive-int|null $limit
     * @param positive-int|null $offset
     * @return DataModel[]
     * @throws DatastoreErrorException
     */
    public function where(array $conditions, ?int $limit = null, ?int $offset = null, ?string $orderBy = null, string $order = 'ASC'): array;

    /**
     * Deletes the settings that match the conditions.
     *
     * @param array<int, mixed> $conditions Conditions, as where() takes them.
     * @throws DatastoreErrorException
     */
    public function deleteWhere(array $conditions): void;
}
