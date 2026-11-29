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
    /**
     * What tells this happening apart from a later one of the same kind for
     * the same collaborator, such as a second join into the same programs,
     * since the event carries no time and no record of its own. The raiser
     * may pass one. Otherwise each event object gets a fresh random one,
     * 16 hex characters, kept for the object's life, so a redelivered event
     * keeps its id and two raisings never share one. Rule triggers put it in
     * the subject's `recordIds` under `happening`, so it reaches the key.
     */
    public readonly string $happeningId;

    /**
     * @param string|null $happeningId See {@see $happeningId}. Null for a fresh one.
     * @param int|null $applicationId The application this decline is about, when the raiser knows it, such as the one a member picked on Siren Cloud's Applications card. Null otherwise, and a reader that needs the application finds it itself. Callers pass it by name.
     */
    public function __construct(public readonly Collaborator $collaborator, ?string $happeningId = null, public readonly ?int $applicationId = null)
    {
        $this->happeningId = $happeningId ?? bin2hex(random_bytes(8));
    }

    public static function getId(): string
    {
        return 'collaborator_application_declined';
    }
}
