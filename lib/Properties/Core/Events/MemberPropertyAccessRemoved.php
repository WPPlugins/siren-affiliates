<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A member of the org can no longer reach a Property they could reach before.
 *
 * @see \Siren\Memberships\Service\Rest\SetMemberProperties
 */
final class MemberPropertyAccessRemoved implements Event
{
    public function __construct(
        public readonly int $userId,
        public readonly int $propertyId,
    ) {
    }

    public static function getId(): string
    {
        return 'member_property_access_removed';
    }
}
