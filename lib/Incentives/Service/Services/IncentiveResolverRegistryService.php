<?php

namespace Siren\Incentives\Service\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Incentives\Core\Events\IncentiveResolverRegistryInitiated;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Service\Registries\IncentiveResolverRegistry;

class IncentiveResolverRegistryService implements IncentiveResolverStorageService
{
    protected IncentiveResolverRegistry $storage;
    protected EventStrategy $events;
    protected InstanceProvider $provider;
    /**
     * @var true
     */
    protected bool $ran = false;

    public function __construct(IncentiveResolverRegistry $storage, EventStrategy $events, InstanceProvider $provider)
    {
        $this->events = $events;
        $this->storage = $storage;
        $this->provider = $provider;
    }

    /**
     * @inheritDoc
     * @see IncentiveResolverRegistry
     */
    public function delete(string $id)
    {
        $this->storage->delete($id);
    }

    /**
     * Initializes the registry.
     * @return $this
     */
    private function initRegistry()
    {
        if(!$this->ran){
            $this->events->broadcast(new IncentiveResolverRegistryInitiated($this->storage, $this->provider));
            $this->ran = true;
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function get(string $id): ?IncentiveResolver
    {
        $instance = $this->initRegistry()->storage->get($id);

        if($instance instanceof IncentiveResolver){
            return $instance;
        }

        return null;
    }

    /**
     * @inheritDoc
     * @see IncentiveResolverRegistry
     */
    public function getKeys(): array
    {
        return $this->initRegistry()->storage->getKeys();
    }

    public function getResolvers(): array
    {
        return $this->initRegistry()->storage->getAll();
    }
}