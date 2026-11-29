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
     * Creates a mapping that must be the only one of its local type for the
     * external record, and refuses a second one even when two requests insert
     * at the same moment.
     *
     * The plain create() cannot promise that: several local records may share
     * an external id, so nothing stops two concurrent inserts for the same
     * external record. This stores {@see Mapping::uniqueKeyFor()} with the
     * row, under a UNIQUE index, and reports the database's own duplicate-key
     * error as a {@see DuplicateEntryException} as well.
     *
     * A mapping created before the key existed has no key, so this does not
     * see it. A caller that must respect those looks the mapping up first.
     *
     * @param array<string, mixed> $attributes localId, localType, externalId, externalType.
     * @return DataModel
     * @throws DuplicateEntryException When the external record is already mapped.
     * @throws DatastoreErrorException
     */
    public function createUnique(array $attributes): DataModel;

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
     * External IDs are stored as strings (CHAR column), so both numeric IDs
     * (WooCommerce order numbers) and string IDs (Stripe payment intents)
     * are supported.
     *
     * @param string $externalType
     * @param string $localType
     * @param int|string $externalId
     * @return Mapping The remote ID
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function getByExternalId($externalId, string $externalType, string $localType): Mapping;

    /**
     * Returns the only mapping for an external identity, or null when absent.
     * Rejects ambiguous and case-insensitive matches that differ from the requested identity.
     */
    public function findUniqueByExternalIdentity(string $externalId, string $externalType, string $localType): ?Mapping;

    /** Rejects an external identity that cannot be stored without truncation. */
    public function validateExternalIdentity(string $externalId, string $externalType): void;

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

    /**
     * Deletes the mappings that meet every one of the conditions, such as a
     * collaborator's account mapping at one store. Unlike the vendor
     * interface's own `deleteWhere()`, whose docblock types the conditions
     * wrongly, it takes the list of clauses the datastores take.
     *
     * @param array<int, array{column: string, operator: string, value: mixed}> $conditions
     * @throws DatastoreErrorException
     */
    public function deleteMatching(array $conditions): void;
}
