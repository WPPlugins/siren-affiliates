<?php

namespace Siren\Metrics\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces\DistributorMetricTypeDatastore;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Metrics\Core\Interfaces\DistributorEligibilityResolverProviderService;

class CollaboratorActiveDistributorService
{
    protected DistributorMetricTypeDatastore $distributorMetricTypes;
    protected DistributorDatastore $distributors;
    protected LoggerStrategy $logger;
    protected DistributorEligibilityResolverProviderService $eligibilityProvider;

    public function __construct(
        DistributorMetricTypeDatastore                    $distributorMetricTypes,
        LoggerStrategy                                    $logger,
        DistributorEligibilityResolverProviderService     $eligibilityProvider,
        DistributorDatastore                              $distributors
    )
    {
        $this->logger = $logger;
        $this->eligibilityProvider = $eligibilityProvider;
        $this->distributors = $distributors;
        $this->distributorMetricTypes = $distributorMetricTypes;
    }

    /**
     * Gets the active distributors for this metric type and collaborator.
     *
     * Eligibility is sourced from every registered resolver — direct
     * junction bindings in Core, group-binding membership in Plus, etc.
     * The result is the union, filtered to distributors whose status is
     * active.
     *
     * @param string $metricType
     * @param int $collaboratorId
     * @return Distributor[]
     */
    public function getActiveDistributorIds(string $metricType, int $collaboratorId): array
    {
        try {
            // First, get all distributor IDs associated with this metric type.
            $distributorMetricTypes = $this->distributorMetricTypes->andWhere([
                ['column' => 'metricType', 'operator' => '=', 'value' => $metricType]
            ]);

            $distributorIdsForMetricType = Arr::pluck($distributorMetricTypes, 'distributorId');

            if (empty($distributorIdsForMetricType)) {
                return [];
            }

            // Filter the candidates to distributors the collaborator is
            // eligible for via any registered resolver (direct binding,
            // group binding, etc.). Lower tiers see only Core's
            // direct-binding result; Plus adds group-bound distributors on
            // top.
            $eligibleDistributorIds = $this->eligibilityProvider->getEligibleDistributorIds(
                $collaboratorId,
                $distributorIdsForMetricType
            );

            if (empty($eligibleDistributorIds)) {
                return [];
            }

            // Finally, go get the active distributor ID objects.
            return $this->distributors->andWhere([
                ['column' => 'id', 'operator' => 'IN', 'value' => $eligibleDistributorIds],
                ['column' => 'status', 'operator' => '=', 'value' => 'active']
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }
}