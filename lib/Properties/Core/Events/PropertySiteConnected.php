<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A WordPress site connected to its Property through the Siren Cloud
 * connector, by holding a webhook subscription for the first time or again
 * after a disconnect.
 *
 * @see \Siren\Webhooks\Service\Services\ConnectorWebhookService::replace()
 */
final class PropertySiteConnected implements Event
{
    public function __construct(
        public readonly int $propertyId,
    ) {
    }

    public static function getId(): string
    {
        return 'property_site_connected';
    }
}
