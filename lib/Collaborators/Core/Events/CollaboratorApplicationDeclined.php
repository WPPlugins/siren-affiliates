<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * An application was declined: someone who applied, and was waiting to
 * confirm their address or for approval, moved to `rejected`.
 *
 * It fires once, from every path that declines, with the collaborator as
 * they stand after the change. A collaborator the org created itself, who
 * never applied, raises nothing when rejected.
 *
 * @see \Siren\Collaborators\Core\Services\ApplicationDecisions Raises it.
 */
final class CollaboratorApplicationDeclined implements Event
{
    public function __construct(public readonly Collaborator $collaborator)
    {
    }

    public static function getId(): string
    {
        return 'collaborator_application_declined';
    }
}
