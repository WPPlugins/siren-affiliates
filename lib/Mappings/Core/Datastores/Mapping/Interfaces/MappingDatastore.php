<?php

namespace Siren\Mappings\Core\Datastores\Mapping\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Mappings\Core\Models\Mapping;

interface MappingDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts
{
    /**
     * Creates a mapping record from the provided attributes.
     *
     * @param array<string, mixed> $attributes
     * @return DataModel
     * @throws DuplicateEntryException
     * @throws DatastoreErrorException
     * @see \Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore::create
     */
    public function create(array $attributes): DataModel;

    /**
     * Finds a single mapping based on the provided details.
     *
     * @param int $localId
     * @param string $localType
     * @param int $externalId
     * @param string $externalType
     * @return mixed
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function find(int $localId, string $localType, int $externalId, string $externalType): Mapping;

    /**
     * Finds a single mapping based on the provided details.
     *
     * @param int $localId
     * @param string $localType
     * @param int $externalId
     * @param string $externalType
     * @return void
     * @throws DatastoreErrorException
     */
    public function delete(int $localId, string $localType, int $externalId, string $externalType): void;

    /**
     * Gets the mapping based on the local ID.
     *
     * @param string $externalType
     * @param string $localType
     * @param int $localId
     * @return Mapping The remote ID
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function getByLocalId(int $localId, string $localType, string $externalType): Mapping;

    /**
     * Gets the mapping based on the remote ID.
     *
     * @param string $externalType
     * @param string $localType
     * @param int $externalId
     * @return Mapping The remote ID
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function getByExternalId(int $externalId, string $externalType, string $localType): Mapping;

    /**
     * Deletes all mappings for the given local ID.
     *
     * @param int $localId
     * @param string $localType
     * @return mixed
     * @throws DatastoreErrorException
     */
    public function deleteMappingsForLocalId(int $localId, string $localType): void;

    /**
     * Deletes all mappings for the given external ID.
     *
     * @param int $externalId
     * @param string $externalType
     * @return mixed
     * @throws DatastoreErrorException
     */
    public function deleteMappingsForExternalId(int $externalId, string $externalType): void;
}
