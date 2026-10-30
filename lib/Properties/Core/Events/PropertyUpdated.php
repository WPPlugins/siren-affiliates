<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A Property's name, address or status changed.
 *
 * {@see \Siren\Properties\Core\Services\PropertyService::update()} sends
 * this after the row is stored, as the Edit Property screen saves it, so the
 * change shows in the Property's activity. A save that changes nothing sends
 * nothing.
 */
final class PropertyUpdated implements Event
{
    public function __construct(
        public readonly int $propertyId,
    ) {
    }

    public static function getId(): string
    {
        return 'property_updated';
    }
}
