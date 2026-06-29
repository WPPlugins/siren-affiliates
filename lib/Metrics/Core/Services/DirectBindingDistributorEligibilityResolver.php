<?php

namespace Siren\Metrics\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Interfaces\CollaboratorsDistributorsDatastore;
use Siren\Distributions\Core\Models\CollaboratorsDistributors;
use Siren\Metrics\Core\Interfaces\DistributorEligibilityResolver;

/**
 * Core eligibility resolver: the collaborator is eligible for a
 * distributor if they have a direct row in the
 * collaboratorsDistributors junction. This is the historical behavior
 * and the only Lite/Essentials path.
 *
 * Higher tiers (Plus) add their own resolvers; the eligibility service
 * unions across all of them.
 */
class DirectBindingDistributorEligibilityResolver implements DistributorEligibilityResolver
{
    public function __construct(
        protected CollaboratorsDistributorsDatastore $collaboratorsDistributors
    ) {}

    /**
     * @inheritDoc
     * @throws DatastoreErrorException
     */
    public function resolveEligibleDistributorIds(int $collaboratorId, array $candidateDistributorIds): array
    {
        if (empty($candidateDistributorIds)) {
            return [];
        }

        $bindings = $this->collaboratorsDistributors->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'distributorId', 'operator' => 'IN', 'value' => $candidateDistributorIds],
        ]);

        return Arr::map(
            $bindings,
            fn(CollaboratorsDistributors $row) => $row->getDistributorId()
        );
    }

    /**
     * @inheritDoc
     * @throws DatastoreErrorException
     */
    public function resolveAllEligibleDistributorIds(int $collaboratorId): array
    {
        $bindings = $this->collaboratorsDistributors->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
        ]);

        return Arr::map(
            $bindings,
            fn(CollaboratorsDistributors $row) => $row->getDistributorId()
        );
    }
}
