<?php

namespace Siren\EventForwarding\Core\Interfaces;

/**
 * Looks up the codecs that turn Siren events into their wire format and back.
 *
 * @see \Siren\EventForwarding\Core\Services\EventCodecRegistryService
 */
interface EventCodecStorageService
{
    /**
     * The codec registered under a slug, or null when there is none.
     */
    public function get(string $slug): ?EventCodec;

    /**
     * The codec for an event class, or null when the event has no wire format.
     *
     * @param class-string $eventClass
     */
    public function getForEventClass(string $eventClass): ?EventCodec;

    /**
     * @return string[] Every registered slug.
     */
    public function getKeys(): array;

    /**
     * @return array<string, EventCodec> Every registered codec, keyed by slug.
     */
    public function getAll(): array;
}
