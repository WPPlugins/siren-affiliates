<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A store's migration created a collaborator record in Siren Cloud.
 *
 * The record works for the store straight away. Its person hears from Siren
 * after the row landed: an invitation to activate their account, or, when
 * the record waits to merge into a collaborator the person already is, a
 * request to confirm the merge.
 *
 * @see \Siren\Properties\Service\Listeners\TellMigratedCollaborators
 */
final class MigratedCollaboratorCreated implements Event
{
    public function __construct(
        public readonly int $collaboratorId,
        public readonly int $propertyId,
        public readonly ?int $mergeInto = null,
    ) {
    }

    public static function getId(): string
    {
        return 'siren_migrated_collaborator_created';
    }
}
