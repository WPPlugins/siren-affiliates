<?php

namespace Siren\Engagements\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Engagements\Core\Events\ProgramEligibilityResolverRegistryInitiated;
use Siren\Engagements\Core\Interfaces\ProgramEligibilityResolver;
use Siren\Engagements\Core\Interfaces\ProgramEligibilityResolverProviderService as ProgramEligibilityResolverProviderServiceInterface;
use Siren\Engagements\Core\Registries\ProgramEligibilityResolverRegistry;
use Siren\Engagements\Core\Services\DirectBindingProgramEligibilityResolver;

/**
 * Concrete eligibility provider. Broadcasts the registry-initiated event
 * once on first call so every tier's resolver gets registered, then walks
 * the registry and unions results.
 *
 * The registry stores lazy factories at registration time, but the vendor
 * `WithGet::getAll()` trait resolves each factory on read — so `getAll()`
 * yields the resolved {@see ProgramEligibilityResolver} instances, not the
 * factories themselves.
 */
class ProgramEligibilityResolverProviderService implements ProgramEligibilityResolverProviderServiceInterface
{
    protected bool $registryInitiated = false;

    public function __construct(
        protected ProgramEligibilityResolverRegistry $registry,
        protected EventStrategy                      $events,
        protected InstanceProvider                   $provider
    ) {}

    private function initRegistry(): void
    {
        if ($this->registryInitiated) {
            return;
        }

        $this->events->broadcast(
            new ProgramEligibilityResolverRegistryInitiated($this->registry, $this->provider)
        );
        $this->registryInitiated = true;
    }

    /**
     * @inheritDoc
     * @throws DatastoreErrorException
     */
    public function getEligibleProgramIds(int $collaboratorId, array $candidateProgramIds): array
    {
        if (empty($candidateProgramIds)) {
            return [];
        }

        $this->initRegistry();

        $eligible = [];
        /** @var ProgramEligibilityResolver $resolver */
        foreach ($this->registry->getAll() as $resolver) {
            foreach ($resolver->resolveEligibleProgramIds($collaboratorId, $candidateProgramIds) as $programId) {
                $eligible[(int) $programId] = true;
            }
        }

        return array_keys($eligible);
    }

    /**
     * @inheritDoc
     * @throws DatastoreErrorException
     */
    public function getProgramIdsEligibleWithoutDirectBinding(int $collaboratorId, array $candidateProgramIds): array
    {
        if (empty($candidateProgramIds)) {
            return [];
        }

        $this->initRegistry();

        $eligible = [];
        /** @var ProgramEligibilityResolver $resolver */
        foreach ($this->registry->getAll() as $resolver) {
            if ($resolver instanceof DirectBindingProgramEligibilityResolver) {
                continue;
            }

            foreach ($resolver->resolveEligibleProgramIds($collaboratorId, $candidateProgramIds) as $programId) {
                $eligible[(int) $programId] = true;
            }
        }

        return array_keys($eligible);
    }

    /**
     * @inheritDoc
     * @throws DatastoreErrorException
     */
    public function getAllEligibleProgramIds(int $collaboratorId): array
    {
        $this->initRegistry();

        $eligible = [];
        /** @var ProgramEligibilityResolver $resolver */
        foreach ($this->registry->getAll() as $resolver) {
            foreach ($resolver->resolveAllEligibleProgramIds($collaboratorId) as $programId) {
                $eligible[(int) $programId] = true;
            }
        }

        return array_keys($eligible);
    }
}
