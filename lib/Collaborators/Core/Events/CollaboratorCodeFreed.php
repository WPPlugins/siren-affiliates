<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A code was freed through the REST API, as a connected WordPress site's
 * coupon panel frees one. It names the collaborators who held it.
 *
 * Sent only when someone held the code. Siren's own services that write the
 * alias datastore directly announce their own changes.
 */
final class CollaboratorCodeFreed implements Event
{
    /**
     * @param list<int> $formerHolderIds
     */
    public function __construct(
        public readonly string $code,
        public readonly string $type,
        public readonly array $formerHolderIds,
    ) {
    }

    public static function getId(): string
    {
        return 'collaborator_code_freed';
    }
}
