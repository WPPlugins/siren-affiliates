<?php

namespace Siren\Programs\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Interfaces\ProgramReadinessCheck;
use Siren\Programs\Core\Registries\ProgramReadinessCheckRegistry;

/**
 * Broadcast once, the first time ProgramReadinessService needs its rules.
 * Each package adds the checks it owns through addCheck(), each stored as a
 * lazy factory, so a check is built only when readiness runs. Programs adds
 * CoreProgramReadinessCheck (RegisterCoreProgramReadinessCheck). Plus adds
 * CascadeGroupReadinessCheck (RegisterCascadeGroupReadinessCheck). Follows
 * ProgramEligibilityResolverRegistryInitiated.
 */
final class ProgramReadinessCheckRegistryInitiated implements Event
{
    public function __construct(
        protected readonly ProgramReadinessCheckRegistry $registry,
        protected readonly InstanceProvider $provider
    ) {
    }

    /**
     * Adding the same class twice replaces the earlier factory.
     *
     * @param class-string<ProgramReadinessCheck> $checkClass
     */
    public function addCheck(string $checkClass): void
    {
        $this->registry->set($checkClass, fn() => $this->provider->get($checkClass));
    }

    /**
     * @param class-string<ProgramReadinessCheck> $checkClass
     */
    public function deleteCheck(string $checkClass): void
    {
        $this->registry->delete($checkClass);
    }

    public static function getId(): string
    {
        return 'program_readiness_check_registry_initiated';
    }
}
