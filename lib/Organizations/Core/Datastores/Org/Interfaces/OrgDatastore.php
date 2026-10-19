<?php

namespace Siren\Organizations\Core\Datastores\Org\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Organizations\Core\Models\Org;

interface OrgDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets a site by its slug.
     *
     * @param string $slug
     * @return Org
     */
    public function getBySlug(string $slug): Org;

    /**
     * Query with conditions, using AND.
     *
     * Redeclared from {@see \PHPNomad\Datastore\Interfaces\DatastoreHasWhere}
     * to bind the return type to this datastore's model.
     *
     * @param array{column: string, operator: string, value: mixed}[] $conditions
     * @param positive-int|null $limit
     * @param positive-int|null $offset
     * @return Org[]
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public function andWhere(array $conditions, ?int $limit = null, ?int $offset = null, ?string $orderBy = null, string $order = 'ASC'): array;

    /**
     * Gets a site by its API key.
     *
     * @param string $apiKey
     * @return Org
     */
    public function getByApiKey(string $apiKey): Org;
}
