<?php

namespace Siren\EventForwarding\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\EventCodecRegistry;

/**
 * Broadcast the first time the event codec registry is read, so codecs can
 * be added to it.
 *
 * Core codecs are added by
 * {@see \Siren\EventForwarding\Core\Listeners\RegisterCoreEventCodecs}. An extension
 * that raises an event of its own can add a codec for it here, and a
 * connected site can then forward that event too.
 */
final class EventCodecRegistryInitiated implements Event
{
    public function __construct(
        protected readonly EventCodecRegistry $registry,
        protected readonly InstanceProvider $provider
    ) {
    }

    /**
     * Adds a codec, built through the container when first used.
     *
     * @param class-string<EventCodec> $codecClass
     */
    public function addCodec(string $codecClass): void
    {
        $this->registry->set($codecClass::getSlug(), fn() => $this->provider->get($codecClass));
    }

    /**
     * Removes the codec registered under a slug.
     */
    public function deleteCodec(string $slug): void
    {
        $this->registry->delete($slug);
    }

    public static function getId(): string
    {
        return 'event_codec_registry_initiated';
    }
}
