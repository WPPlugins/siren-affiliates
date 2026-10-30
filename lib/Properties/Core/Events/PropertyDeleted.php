<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A Property was deleted.
 *
 * Carries the name the Property had, since its row is gone and its activity
 * can no longer read it. Nothing on main deletes a Property yet. A writer
 * that does sends this after the row is removed.
 */
final class PropertyDeleted implements Event
{
    public function __construct(
        public readonly int $propertyId,
        public readonly string $name,
    ) {
    }

    public static function getId(): string
    {
        return 'property_deleted';
    }
}
