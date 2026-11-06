<?php

namespace Siren\Organizations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Organizations\Core\Models\Org;

/**
 * An admin gave the organization a new slug.
 *
 * Carries the org as it reads now, the slug it had before, and the user who
 * changed it. The old slug is free the moment this fires: no redirect is kept
 * and no other record holds it.
 *
 * @see \Siren\Organizations\Service\Services\OrgSlugChanger
 */
final class OrgSlugChanged implements Event
{
    public function __construct(
        public readonly Org $org,
        public readonly string $previousSlug,
        public readonly int $actingUserId,
    ) {
    }

    public static function getId(): string
    {
        return 'org_slug_changed';
    }
}
