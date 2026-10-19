<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\EventForwarding\Core\Events\EventCodecRegistryInitiated;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Interfaces\EventCodecStorageService;

/**
 * Resolves event codecs registered through {@see EventCodecRegistryInitiated}.
 *
 * The registration event is broadcast on first use, so nothing is built
 * until a codec is needed.
 */
class EventCodecRegistryService implements EventCodecStorageService
{
    protected EventCodecRegistry $storage;
    protected bool $ran = false;

    public function __construct(
        protected EventStrategy $events,
        protected InstanceProvider $provider
    ) {
        $this->storage = new EventCodecRegistry();
    }

    private function initRegistry(): static
    {
        if (!$this->ran) {
            $this->ran = true;
            $this->events->broadcast(new EventCodecRegistryInitiated($this->storage, $this->provider));
        }

        return $this;
    }

    /** @inheritDoc */
    public function get(string $slug): ?EventCodec
    {
        $codec = $this->initRegistry()->storage->get($slug);

        return $codec instanceof EventCodec ? $codec : null;
    }

    /** @inheritDoc */
    public function getForEventClass(string $eventClass): ?EventCodec
    {
        foreach ($this->getAll() as $codec) {
            if ($codec::getEventClass() === $eventClass) {
                return $codec;
            }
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
        $codecs = [];

        foreach ($this->initRegistry()->storage->getAll() as $slug => $codec) {
            if ($codec instanceof EventCodec) {
                $codecs[(string) $slug] = $codec;
            }
        }

        return $codecs;
    }
}
