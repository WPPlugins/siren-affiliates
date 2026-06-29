<?php

namespace Siren\Utilities\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Interfaces\RepairAction;
use Siren\Utilities\Service\Registries\RepairActionRegistry;

/**
 * Broadcast once per request the first time the repair-action registry
 * is queried. Listeners call $event->addAction($repairClass) to
 * contribute their repair; the class is resolved through the container
 * only when a user actually triggers that repair.
 *
 * Matches the canonical 3-tier Siren registry pattern used by every
 * other registry (see
 * {@see \Siren\Incentives\Core\Events\IncentiveResolverRegistryInitiated}).
 */
class RepairActionsRequested implements Event
{
    protected RepairActionRegistry $registry;
    protected InstanceProvider $provider;

    public function __construct(RepairActionRegistry $registry, InstanceProvider $provider)
    {
        $this->registry = $registry;
        $this->provider = $provider;
    }

    /**
     * @param class-string<RepairAction> $repairClass
     */
    public function addAction(string $repairClass): void
    {
        $this->registry->set(
            $repairClass::getId(),
            fn() => $this->provider->get($repairClass)
        );
    }

    public function deleteAction(string $id): void
    {
        $this->registry->delete($id);
    }

    public static function getId(): string
    {
        return 'repair_actions_requested';
    }
}
