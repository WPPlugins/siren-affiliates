<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A program became eligible to run on a Property.
 *
 * @see \Siren\Properties\Core\Services\ProgramPropertyService::setFor()
 */
final class ProgramAddedToProperty implements Event
{
    public function __construct(
        public readonly int $programId,
        public readonly int $propertyId,
    ) {
    }

    public static function getId(): string
    {
        return 'program_added_to_property';
    }
}
