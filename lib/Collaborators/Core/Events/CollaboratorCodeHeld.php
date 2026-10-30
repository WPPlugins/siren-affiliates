<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A code was given to a collaborator through the REST API, as a connected
 * WordPress site's coupon panel and an API key write one.
 *
 * Siren's own services that write the alias datastore directly announce
 * their own changes, so this covers only what arrives through the route.
 */
final class CollaboratorCodeHeld implements Event
{
    public function __construct(
        public readonly string $code,
        public readonly string $type,
        public readonly int $collaboratorId,
    ) {
    }

    public static function getId(): string
    {
        return 'collaborator_code_held';
    }
}
