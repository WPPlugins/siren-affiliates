<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A Property's connected inbound source was given a new signing secret.
 *
 * The secret itself is never carried. `sourceLabel` is the name people
 * know the source by, such as Stripe.
 *
 * @see \Siren\Inbound\Service\Services\InboundConnectionService::configure()
 */
final class PropertyIntegrationSecretReplaced implements Event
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
        return 'property_integration_secret_replaced';
    }
}
