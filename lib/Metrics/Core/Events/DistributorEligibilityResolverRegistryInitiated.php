<?php

namespace Siren\Metrics\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Metrics\Core\Interfaces\DistributorEligibilityResolver;
use Siren\Metrics\Core\Registries\DistributorEligibilityResolverRegistry;

/**
 * Broadcast once on first use of the eligibility provider service.
 * Listeners register their resolver class via addResolver(); each entry is
 * stored as a lazy factory so the resolver is only instantiated when the
 * provider actually iterates.
 *
 * Plus, Pro, and any future tier contribute their resolvers by listening
 * here — no Core modifications required when a new eligibility source is
 * added (group binding, ad-hoc rules, etc.).
 */
final class DistributorEligibilityResolverRegistryInitiated implements Event
{
    public function __construct(
        protected readonly DistributorEligibilityResolverRegistry $registry,
        protected readonly InstanceProvider                       $provider
    ) {}

    /**
     * Registering the same `$resolverClass` twice replaces the prior factory.
     * The registry is keyed by class-string, so a later tier overriding an
     * earlier tier's contribution is intentional — last writer wins.
     *
     * @param class-string<DistributorEligibilityResolver> $resolverClass
     */
    public function addResolver(string $resolverClass): void
    {
        $this->registry->set($resolverClass, fn() => $this->provider->get($resolverClass));
    }

    /**
     * @param class-string<DistributorEligibilityResolver> $resolverClass
     */
    public function deleteResolver(string $resolverClass): void
    {
        $this->registry->delete($resolverClass);
    }

    public static function getId(): string
    {
        return 'distributor_eligibility_resolver_registry_initiated';
    }
}
