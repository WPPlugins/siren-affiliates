<?php

namespace Siren\Utilities\Service\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Utilities\Core\Events\RepairActionsRequested;
use Siren\Utilities\Core\Interfaces\RepairAction;
use Siren\Utilities\Core\Interfaces\UtilitiesExposurePolicy;
use Siren\Utilities\Core\Models\RepairActionDescription;
use Siren\Utilities\Service\Registries\RepairActionRegistry;
use Siren\Jobs\Service\Providers\NullJobContext;

/**
 * Resolves repair actions by id. On the first lookup each request,
 * broadcasts {@see RepairActionsRequested} so listeners register their
 * class-strings; later lookups hit the cached registry directly.
 *
 * Matches the canonical 3-tier Siren registry pattern used everywhere
 * else in the codebase — see
 * {@see \Siren\Incentives\Service\Services\IncentiveResolverRegistryService}
 * for the reference shape.
 */
class RepairActionService
{
    protected RepairActionRegistry $storage;
    protected EventStrategy $events;
    protected InstanceProvider $provider;
    protected bool $ran = false;

    public function __construct(
        RepairActionRegistry $storage,
        EventStrategy $events,
        InstanceProvider $provider,
        protected UtilitiesExposurePolicy $exposure
    ) {
        $this->storage = $storage;
        $this->events = $events;
        $this->provider = $provider;
    }

    /**
     * @return array<string, RepairAction>
     */
    public function collect(): array
    {
        return $this->initRegistry()->storage->getAll();
    }

    /**
     * @return list<RepairActionDescription>
     */
    public function describe(): array
    {
        $descriptions = [];
        foreach ($this->collect() as $action) {
            // A repair this platform does not let the caller run is not listed.
            if (!$this->exposure->allowsRepair($action)) {
                continue;
            }

            $descriptions[] = new RepairActionDescription(
                $action::getId(),
                $action->getLabel(),
                $action->getDescription(),
                $action->getArgs(),
            );
        }
        return $descriptions;
    }

    public function find(string $id): ?RepairAction
    {
        $instance = $this->initRegistry()->storage->get($id);
        return $instance instanceof RepairAction ? $instance : null;
    }

    /**
     * Whether the repair exists and this platform lets the caller run it.
     */
    public function isAllowed(string $id): bool
    {
        $action = $this->find($id);

        return $action !== null && $this->exposure->allowsRepair($action);
    }

    /**
     * Convenience single-pass runner for CLI / admin scripts. Provides
     * a {@see NullJobContext} so batch-aware repairs can still be
     * invoked — they simply won't continueAs since nothing's listening.
     * Production paths go through the Jobs framework
     * ({@see \Siren\Utilities\Service\Executors\RepairJobExecutor}), not
     * this method.
     *
     * @param array<string, mixed> $args
     */
    public function run(string $id, array $args = []): string
    {
        $action = $this->find($id);
        if ($action === null) {
            throw new \InvalidArgumentException(\esc_html("Unknown repair action: {$id}"));
        }
        return $action->run($args, new NullJobContext());
    }

    private function initRegistry(): self
    {
        if (!$this->ran) {
            $this->events->broadcast(
                new RepairActionsRequested($this->storage, $this->provider)
            );
            $this->ran = true;
        }
        return $this;
    }
}
