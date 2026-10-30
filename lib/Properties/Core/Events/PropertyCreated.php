<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A Property was created in the current org.
 *
 * Sent after the row is stored, whether an admin added it, a connected site
 * ingested for the first time, or an organization with none set up an
 * integration.
 *
 * @see \Siren\Properties\Core\Services\PropertyService::create()
 */
final class PropertyCreated implements Event
{
    public function __construct(
        public readonly int $propertyId,
    ) {
    }

    public static function getId(): string
    {
        return 'property_created';
    }
}
