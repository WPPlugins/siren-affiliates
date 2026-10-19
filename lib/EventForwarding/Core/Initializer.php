<?php

namespace Siren\EventForwarding\Core;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\EventForwarding\Core\Events\EventCodecRegistryInitiated;
use Siren\EventForwarding\Core\Interfaces\EventCodecStorageService;
use Siren\EventForwarding\Core\Listeners\RegisterCoreEventCodecs;
use Siren\EventForwarding\Core\Services\EventCodecRegistryService;
use Siren\EventForwarding\Core\Interfaces\TrackingTokenResolver;
use Siren\EventForwarding\Core\Services\MergeFollowingTrackingTokenResolver;

/**
 * The wire format a connected site forwards Siren events in.
 *
 * This domain holds only the codecs and the envelope. It has no routes and
 * ships in every tier, so the free plugin can encode the events it forwards.
 * The ingestion endpoint that decodes them lives in the Events domain and is
 * wired on Siren Cloud only.
 */
final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners
{
    use HasSettableContainer;

    /**
     * @return array<class-string, class-string|array<class-string>>
     */
    public function getClassDefinitions(): array
    {
        return [
            EventCodecRegistryService::class => EventCodecStorageService::class,
            MergeFollowingTrackingTokenResolver::class => TrackingTokenResolver::class,
        ];
    }

    /**
     * @return array<class-string, class-string|array<class-string>>
     */
    public function getListeners(): array
    {
        return [
            EventCodecRegistryInitiated::class => RegisterCoreEventCodecs::class,
        ];
    }
}
