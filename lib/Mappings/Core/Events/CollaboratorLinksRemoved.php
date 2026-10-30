<?php

namespace Siren\Mappings\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Collaborators' links to outside records were removed through the REST
 * API, as a connected WordPress site's product panel takes an owner off a
 * product. It names each link that was removed.
 *
 * Sent only when a link was removed. Siren's own services that write the
 * mapping datastore directly announce their own changes.
 */
final class CollaboratorLinksRemoved implements Event
{
    /**
     * @param list<array{collaboratorId: int, externalId: string, externalType: string}> $links
     */
    public function __construct(
        public readonly array $links,
    ) {
    }

    public static function getId(): string
    {
        return 'collaborator_links_removed';
    }
}
