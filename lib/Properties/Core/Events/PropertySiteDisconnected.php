<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * The WordPress site behind a Property was disconnected, by the site itself
 * or by an org admin.
 *
 * @see \Siren\Webhooks\Service\Services\ConnectedSiteDisconnector
 */
final class PropertySiteDisconnected implements Event
{
    public function __construct(
        public readonly int $propertyId,
    ) {
    }

    public static function getId(): string
    {
        return 'property_site_disconnected';
    }
}
