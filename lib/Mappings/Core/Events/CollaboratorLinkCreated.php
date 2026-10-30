<?php

namespace Siren\Mappings\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A collaborator was linked to an outside record through the REST API, as a
 * connected WordPress site's product panel adds a product owner.
 *
 * Siren's own services that write the mapping datastore directly announce
 * their own changes, so this covers only what arrives through the route.
 */
final class CollaboratorLinkCreated implements Event
{
    public function __construct(
        public readonly int $collaboratorId,
        public readonly string $externalId,
        public readonly string $externalType,
    ) {
    }

    public static function getId(): string
    {
        return 'collaborator_link_created';
    }
}
