<?php

namespace Siren\Jobs\Service\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Service\Registries\JobExecutorRegistry;

/**
 * Resolves job executors by type. On the first lookup each request,
 * broadcasts {@see JobExecutorRegistryInitiated} so listeners register
 * their executor class-strings; subsequent lookups hit the cached
 * registry directly.
 *
 * Matches the canonical 3-tier Siren registry pattern used by every
 * other registry service in the codebase (see
 * {@see \Siren\Incentives\Service\Services\IncentiveResolverRegistryService}
 * for the reference shape): a standalone {@see JobExecutorRegistry}
 * data class plus this orchestrator plus the
 * {@see JobExecutorRegistryInitiated} event.
 */
class JobExecutorRegistryService
{
    protected JobExecutorRegistry $storage;
    protected EventStrategy $events;
    protected InstanceProvider $provider;
    protected bool $ran = false;

    public function __construct(
        JobExecutorRegistry $storage,
        EventStrategy $events,
        InstanceProvider $provider
    ) {
        $this->storage = $storage;
        $this->events = $events;
        $this->provider = $provider;
    }

    public function find(string $type): ?JobExecutor
    {
        $instance = $this->initRegistry()->storage->get($type);
        return $instance instanceof JobExecutor ? $instance : null;
    }

    /** @return array<string, JobExecutor> */
    public function all(): array
    {
        return $this->initRegistry()->storage->getAll();
    }

    private function initRegistry(): self
    {
        if (!$this->ran) {
            $this->events->broadcast(
                new JobExecutorRegistryInitiated($this->storage, $this->provider)
            );
            $this->ran = true;
        }
        return $this;
    }
}
