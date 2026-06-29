<?php

namespace Siren\Mappings\Core\Facades;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Traits\WithModelAdapterFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreFacadeMethods;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyFacadeMethods;
use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Adapters\MappingAdapter;
use Siren\Mappings\Core\Models\Mapping;

/**
 * Facade for MappingDatastore.
 *
 * Provides a public static interface to the Mapping datastore for managing
 * mappings between local Siren entities and external system entities (used for
 * integrations, synchronization, and cross-system identification).
 *
 * @method static MappingDatastore getContainedInstance() Gets the underlying datastore instance
 * @method static void update(array $args) Updates a mapping record
 * @method static void create(int $id, array $args) Creates a new mapping record
 * @method static array getDataFromModel(Mapping $model) Converts model to array
 * @method static Mapping buildModelFromArray(array $data) Builds model from array
 * @method static Mapping getById(int $id) Gets mapping by ID
 * @method static int countAndWhere(array $args) Counts records matching criteria
 * @method static Mapping[] andWhere(array $args) Queries records matching criteria
 *
 * @package Siren\Mappings\Core\Facades
 */
class Mappings extends Facade
{
    use WithDatastoreFacadeMethods;
    use WithDatastorePrimaryKeyFacadeMethods;
    use WithModelAdapterFacadeMethods;
    use WithInstance;

    /** @inheritDoc */
    protected function getModelAdapterInstance(): string
    {
        return MappingAdapter::class;
    }

    /** @inheritDoc */
    protected function abstractInstance(): string
    {
        return MappingDatastore::class;
    }

    /**
     * Gets the mapping based on the local ID.
     *
     * @param int $localId The ID of the local Siren entity
     * @param string $localType The type of local entity (e.g., 'collaborator', 'conversion')
     * @param string $externalType The external system type (e.g., 'stripe_customer', 'hubspot_contact')
     * @return Mapping The mapping record containing both local and external IDs
     * @throws RecordNotFoundException If no mapping exists for the given combination
     * @throws DatastoreErrorException If a database error occurs
     */
    public static function getByLocalId(int $localId, string $localType, string $externalType): Mapping
    {
        return static::instance()->getContainedInstance()->getByLocalId($localId, $localType, $externalType);
    }

    /**
     * Gets the mapping based on the external ID.
     *
     * @param int $externalId The ID from the external system
     * @param string $externalType The external system type (e.g., 'stripe_customer', 'hubspot_contact')
     * @param string $localType The type of local entity (e.g., 'collaborator', 'conversion')
     * @return Mapping The mapping record containing both local and external IDs
     * @throws RecordNotFoundException If no mapping exists for the given combination
     * @throws DatastoreErrorException If a database error occurs
     */
    public static function getByExternalId(int $externalId, string $externalType, string $localType): Mapping
    {
        return static::instance()->getContainedInstance()->getByExternalId($externalId, $externalType, $localType);
    }

    /**
     * Deletes all mappings for the given local ID.
     *
     * @param int $localId The ID of the local Siren entity
     * @param string $localType The type of local entity (e.g., 'collaborator', 'conversion')
     * @return void
     * @throws DatastoreErrorException If a database error occurs
     */
    public static function deleteMappingsForLocalId(int $localId, string $localType): void
    {
        static::instance()->getContainedInstance()->deleteMappingsForLocalId($localId, $localType);
    }

    /**
     * Deletes all mappings for the given external ID.
     *
     * @param int $externalId The ID from the external system
     * @param string $externalType The external system type (e.g., 'stripe_customer', 'hubspot_contact')
     * @return void
     * @throws DatastoreErrorException If a database error occurs
     */
    public static function deleteMappingsForExternalId(int $externalId, string $externalType): void
    {
        static::instance()->getContainedInstance()->deleteMappingsForExternalId($externalId, $externalType);
    }
}