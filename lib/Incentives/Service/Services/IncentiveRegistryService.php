<?php

namespace Siren\Incentives\Service\Services;

use Siren\Vendor\PHPNomad\Cache\Services\CacheableService;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Utils\Processors\ListFilter;
use Siren\Incentives\Core\Events\IncentiveRegistryInitiated;
use Siren\Incentives\Core\Interfaces\Incentive;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Incentives\Service\Registries\IncentiveRegistry;

class IncentiveRegistryService implements IncentiveStorageService
{
    protected CacheableService $cache;
    protected EventStrategy $events;
    protected bool $ran = false;
    protected IncentiveRegistry $storage;
    protected InstanceProvider $provider;

    public function __construct(EventStrategy $events, InstanceProvider $provider)
    {
        $this->events = $events;
        $this->storage = new IncentiveRegistry();
        $this->provider = $provider;
    }

    /**
     * Initializes the registry.
     * @return $this
     */
    private function initRegistry()
    {
        if (!$this->ran) {
            $this->events->broadcast(new IncentiveRegistryInitiated($this->storage, $this->provider));
            $this->ran = true;
        }

        return $this;
    }

    /** {@inheritDoc} */
    public function get(string $id): ?Incentive
    {
        $instance = $this->initRegistry()->storage->get($id);

        if ($instance instanceof Incentive) {
            return $instance;
        }

        return null;
    }

    /** @inheritDoc */
    public function getIncentivesForConversionType(string $conversionType): array
    {
        return (new ListFilter($this->initRegistry()->storage->getAll()))->in('ConversionTypes', $conversionType)->filter();
    }

    /**
     * @inheritDoc
     * @see IncentiveRegistry
     */
    public function getKeys(): array
    {
        return $this->initRegistry()->storage->getKeys();
    }

    /**
     * @inheritDoc
     */
    public function getAll(): array
    {
        return $this->initRegistry()->storage->getAll();
    }
}