<?php

namespace Siren\Jobs\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Service\Registries\JobExecutorRegistry;

/**
 * Broadcast once per request the first time the executor registry is
 * queried. Domain and platform listeners call $event->addExecutor()
 * with an executor class-string to contribute their binding —
 * recipe_import, repair, telemetry, etc. — matching the canonical 3-
 * tier registry pattern every other Siren registry follows (see
 * {@see \Siren\Incentives\Core\Events\IncentiveResolverRegistryInitiated}).
 *
 * The event holds the {@see JobExecutorRegistry} and the container's
 * {@see InstanceProvider}; addExecutor sets a lazy factory on the
 * registry that only instantiates the class when the registered type
 * is actually looked up. Listeners that register executors are thus
 * free of construction cost at dispatch time.
 *
 * @see \Siren\Jobs\Service\Services\JobExecutorRegistryService
 * @see \Siren\Jobs\Service\Registries\JobExecutorRegistry
 */
class JobExecutorRegistryInitiated implements Event
{
    protected JobExecutorRegistry $registry;
    protected InstanceProvider $provider;

    public function __construct(JobExecutorRegistry $registry, InstanceProvider $provider)
    {
        $this->registry = $registry;
        $this->provider = $provider;
    }

    /**
     * Register a job executor. The class's static
     * {@see JobExecutor::getType()} is the registry key; the class is
     * constructed through the container only when a job of that type
     * actually needs to run.
     *
     * @param class-string<JobExecutor> $executorClass
     */
    public function addExecutor(string $executorClass): void
    {
        $this->registry->set(
            $executorClass::getType(),
            fn() => $this->provider->get($executorClass)
        );
    }

    public function deleteExecutor(string $type): void
    {
        $this->registry->delete($type);
    }

    public static function getId(): string
    {
        return 'siren_job_executor_registry_initiated';
    }
}
