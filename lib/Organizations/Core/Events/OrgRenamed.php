<?php

namespace Siren\Organizations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Organizations\Core\Models\Org;

/**
 * An admin gave the organization a new name.
 *
 * Carries the org as it reads now, the name it had before, and the user who
 * renamed it, so a listener can say who changed what without reading the
 * record again. The slug is not part of a rename.
 *
 * @see \Siren\Organizations\Service\Services\OrgRenamer
 */
final class OrgRenamed implements Event
{
    public function __construct(
        public readonly Org $org,
        public readonly string $previousName,
        public readonly int $actingUserId,
    ) {
    }

    public static function getId(): string
    {
        return 'org_renamed';
    }
}
