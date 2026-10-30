<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A Property's connection to an inbound source got its first signing secret.
 *
 * `sourceLabel` is the name people know the source by, such as Stripe.
 * `mode` is live or test ({@see \Siren\Inbound\Core\Enums\InboundMode}).
 *
 * @see \Siren\Inbound\Service\Services\InboundConnectionService::configure()
 */
final class PropertyIntegrationConnected implements Event
{
    public function __construct(
        public readonly int $propertyId,
        public readonly string $sourceSlug,
        public readonly string $mode,
        public readonly string $sourceLabel,
    ) {
    }

    public static function getId(): string
    {
        return 'property_integration_connected';
    }
}
