<?php

namespace Siren\Metrics\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Metrics\Core\Events\DistributorEligibilityResolverRegistryInitiated;
use Siren\Metrics\Core\Interfaces\DistributorEligibilityResolver;
use Siren\Metrics\Core\Interfaces\DistributorEligibilityResolverProviderService as DistributorEligibilityResolverProviderServiceInterface;
use Siren\Metrics\Core\Registries\DistributorEligibilityResolverRegistry;

/**
 * Concrete eligibility provider. Broadcasts the registry-initiated event
 * once on first call so every tier's resolver gets registered, then walks
 * the registry and unions results.
 *
 * The registry stores lazy factories at registration time, but the vendor
 * `WithGet::getAll()` trait resolves each factory on read — so `getAll()`
 * yields the resolved {@see DistributorEligibilityResolver} instances, not
 * the factories themselves.
 */
class DistributorEligibilityResolverProviderService implements DistributorEligibilityResolverProviderServiceInterface
{
    protected bool $registryInitiated = false;

    public function __construct(
        protected DistributorEligibilityResolverRegistry $registry,
        protected EventStrategy                          $events,
        protected InstanceProvider                       $provider
    ) {}

    private function initRegistry(): void
    {
        if ($this->registryInitiated) {
            return;
        }

        $this->events->broadcast(
            new DistributorEligibilityResolverRegistryInitiated($this->registry, $this->provider)
        );
        $this->registryInitiated = true;
    }

    /**
     * @inheritDoc
     * @throws DatastoreErrorException
     */
    public function getEligibleDistributorIds(int $collaboratorId, array $candidateDistributorIds): array
    {
        if (empty($candidateDistributorIds)) {
            return [];
        }

        $this->initRegistry();

        $eligible = [];
        /** @var DistributorEligibilityResolver $resolver */
        foreach ($this->registry->getAll() as $resolver) {
            foreach ($resolver->resolveEligibleDistributorIds($collaboratorId, $candidateDistributorIds) as $distributorId) {
                $eligible[(int) $distributorId] = true;
            }
        }

        return array_keys($eligible);
    }

    /**
     * @inheritDoc
     * @throws DatastoreErrorException
     */
    public function getAllEligibleDistributorIds(int $collaboratorId): array
    {
        $this->initRegistry();

        $eligible = [];
        /** @var DistributorEligibilityResolver $resolver */
        foreach ($this->registry->getAll() as $resolver) {
            foreach ($resolver->resolveAllEligibleDistributorIds($collaboratorId) as $distributorId) {
                $eligible[(int) $distributorId] = true;
            }
        }

        return array_keys($eligible);
    }
}
