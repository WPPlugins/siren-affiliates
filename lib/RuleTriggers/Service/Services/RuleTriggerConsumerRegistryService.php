<?php

namespace Siren\RuleTriggers\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\RuleTriggers\Core\Events\RuleTriggerConsumerRegistryInitiated;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerConsumerStorageService;
use Siren\RuleTriggers\Core\Registries\RuleTriggerConsumerRegistry;
use Siren\Utilities\Core\Traits\FillsPieceRegistryOnce;

/**
 * The rule trigger consumers, filled the first time anything reads them, by
 * every handler of {@see RuleTriggerConsumerRegistryInitiated}, through the
 * shared fill guard. No core consumer exists, so it has no core ids and an
 * empty registry is normal on a build with no consumer.
 */
class RuleTriggerConsumerRegistryService implements RuleTriggerConsumerStorageService
{
    use FillsPieceRegistryOnce;

    protected RuleTriggerConsumerRegistry $registry;

    public function __construct(protected EventStrategy $events, protected LoggerStrategy $logger)
    {
        $this->registry = new RuleTriggerConsumerRegistry();
    }

    public function getAll(): array
    {
        $this->fillOnce();

        return $this->registry->all();
    }

    protected function fill(): void
    {
        $registry = new RuleTriggerConsumerRegistry();
        $this->events->broadcast(new RuleTriggerConsumerRegistryInitiated($registry));
        $this->registry = $registry;
    }

    protected function registryName(): string
    {
        return 'rule trigger consumer';
    }

    protected function coreIds(): array
    {
        return [];
    }

    protected function registeredIds(): array
    {
        return $this->registry->registered();
    }
}
