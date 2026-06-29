<?php

namespace Siren\Engagements\Core\Datastores\Engagement\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Engagements\Core\Models\Engagement;

interface EngagementDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * @param int $opportunityId
     * @param int $programId
     * @param string $orderBy
     * @param string $order
     * @param ?int $limit
     * @return Engagement[]
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function getBindings(int $opportunityId, int $programId, string $orderBy = 'dateCreated', string $order = 'ASC', ?int $limit = null): array;

	/**
	 * Gets the last binding from the provided opportunity and collaborator.
	 *
	 * @param int $opportunityId
	 * @param int $programId
	 *
	 * @return Engagement
	 * @throws RecordNotFoundException
	 * @throws DatastoreErrorException
	 */
	public function getNewestBinding(int $opportunityId, int $programId): Engagement;

	/**
	 * Gets the first binding from the provided opportunity and collaborator.
	 *
	 * @param int $opportunityId
	 * @param int $programId
	 *
	 * @return Engagement
	 * @throws RecordNotFoundException
	 * @throws DatastoreErrorException
	 */
	public function getOldestEngagement(int $opportunityId, int $programId): Engagement;

	/**
	 * Gets the count of bindings from the provided opportunity and collaborator.
	 *
	 * @param int $opportunityId
	 * @param int $programId
	 *
	 * @return int
	 */
	public function getActiveEngagementCount(int $opportunityId, int $programId): int;

    /**
     * Gets a single active engagement associated with the specified collaborator, and group.
     *
     * @param int $collaboratorId
     * @param int $programId
     * @param int $opportunityId
     * @return Engagement
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function getActiveEngagement(int $collaboratorId, int $programId, int $opportunityId): Engagement;

    /**
     * @param int $opportunityId
     * @return Engagement[]
     * @throws DatastoreErrorException
     */
    public function getEngagementsForOpportunity(int $opportunityId): array;
}