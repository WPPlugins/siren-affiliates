<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A program stopped being eligible to run on a Property.
 *
 * A program that leaves its last Property runs on every Property again, since
 * no rows means unscoped.
 *
 * @see \Siren\Properties\Core\Services\ProgramPropertyService::setFor()
 */
final class ProgramRemovedFromProperty implements Event
{
    public function __construct(
        public readonly int $programId,
        public readonly int $propertyId,
    ) {
    }

    public static function getId(): string
    {
        return 'program_removed_from_property';
    }
}
