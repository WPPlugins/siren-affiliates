<?php

namespace Siren\Engagements\Core\Datastores\Engagement;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore as EngagementDatastoreInterface;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastoreHandler;
use Siren\Engagements\Core\Models\Engagement;

class EngagementDatastore implements EngagementDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    public function __construct(
        EngagementDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    /** @inheritDoc */
    public function getBindings(int $opportunityId, int $programId, string $orderBy = 'dateCreated', string $order = 'ASC', ?int $limit = null): array
    {
        // A moved engagement holds opportunity 0 until its opportunity lands.
        // A sale with no opportunity must never find those.
        if ($opportunityId < 1) {
            return [];
        }

        return $this->datastoreHandler->getBindings($opportunityId, $programId, $orderBy, $order);
    }

    /** @inheritDoc */
    public function getNewestBinding(int $opportunityId, int $programId): Engagement
    {
        $bindings = $this->getBindings($opportunityId, $programId, 'dateModified', 'DESC', 1);

        $newestBinding = Arr::first($bindings);

        if (!$newestBinding) {
            throw new RecordNotFoundException('No bindings found for the specified opportunity and group');
        }

        return $newestBinding;
    }

    /** @inheritDoc */
    public function getOldestEngagement(int $opportunityId, int $programId): Engagement
    {
        $bindings = $this->getBindings($opportunityId, $programId, 'dateCreated', 'ASC', 1);

        $newestBinding = Arr::first($bindings);

        if (!$newestBinding) {
            throw new RecordNotFoundException('No bindings found for the specified opportunity and group');
        }

        return $newestBinding;
    }

    public function getActiveEngagementCount(int $opportunityId, int $programId): int
    {
        return $this->datastoreHandler->countAndWhere([
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
            ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ['column' => 'status', 'operator' => '=', 'value' => 'active']
        ]);
    }

    /**
     * @param int $collaboratorId
     * @param int $programId
     * @return Engagement
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function getActiveEngagement(int $collaboratorId, int $programId, int $opportunityId): Engagement
    {
        return $this->datastoreHandler->getActiveEngagement($collaboratorId, $programId, $opportunityId);
    }

    public function getEngagementsForOpportunity(int $opportunityId): array
    {
        return $this->datastoreHandler->andWhere([
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
        ]);
    }
}