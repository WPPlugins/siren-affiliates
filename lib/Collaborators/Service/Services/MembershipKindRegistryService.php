<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Events\MembershipKindRegistryInitiated;
use Siren\Collaborators\Core\Interfaces\MembershipKind;
use Siren\Collaborators\Core\Interfaces\MembershipKindStorageService;
use Siren\Collaborators\Core\Registries\MembershipKindRegistry;

class MembershipKindRegistryService implements MembershipKindStorageService
{
    protected EventStrategy $events;
    protected bool $ran = false;
    protected MembershipKindRegistry $storage;

    public function __construct(EventStrategy $events)
    {
        $this->events = $events;
        $this->storage = new MembershipKindRegistry();
    }

    private function initRegistry(): static
    {
        if (!$this->ran) {
            $this->events->broadcast(new MembershipKindRegistryInitiated($this->storage));
            $this->ran = true;
        }

        return $this;
    }

    /** @inheritDoc */
    public function get(string $id): ?MembershipKind
    {
        $instance = $this->initRegistry()->storage->get($id);

        if ($instance instanceof MembershipKind) {
            return $instance;
        }

        return null;
    }

    /** @inheritDoc */
    public function getKeys(): array
    {
        return $this->initRegistry()->storage->getKeys();
    }

    /** @inheritDoc */
    public function getAll(): array
    {
        return $this->initRegistry()->storage->getAll();
    }
}
