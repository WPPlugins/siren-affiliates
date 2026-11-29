<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Events\MembershipListRegistryInitiated;
use Siren\Collaborators\Core\Interfaces\MembershipList;
use Siren\Collaborators\Core\Interfaces\MembershipListStorageService;
use Siren\Collaborators\Core\Registries\MembershipListRegistry;

class MembershipListRegistryService implements MembershipListStorageService
{
    protected bool $ran = false;
    protected MembershipListRegistry $storage;

    public function __construct(protected EventStrategy $events)
    {
        $this->storage = new MembershipListRegistry();
    }

    private function initRegistry(): static
    {
        if (!$this->ran) {
            $this->events->broadcast(new MembershipListRegistryInitiated($this->storage));
            $this->ran = true;
        }

        return $this;
    }

    /** @inheritDoc */
    public function get(string $id): ?MembershipList
    {
        $instance = $this->initRegistry()->storage->get($id);

        return $instance instanceof MembershipList ? $instance : null;
    }

    /** @inheritDoc */
    public function getKeys(): array
    {
        return $this->initRegistry()->storage->getKeys();
    }

    /** @inheritDoc */
    public function getAll(): array
    {
        return array_values(array_filter(
            $this->initRegistry()->storage->getAll(),
            static fn($list): bool => $list instanceof MembershipList
        ));
    }
}
