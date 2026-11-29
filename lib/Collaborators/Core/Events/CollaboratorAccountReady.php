<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;

class CollaboratorAccountReady implements Event
{
    protected Collaborator $collaborator;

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
     * The programs the approval gave, as the approval link names them (RB2-6),
     * or null when the raiser doesn't know them. The approved email's
     * `programs` setting is judged on these, kept with its job, and so never
     * on memberships read later.
     *
     * @var list<int>|null
     */
    public readonly ?array $programIds;

    /**
     * The application this approval is about, when the raiser knows it. On
     * Siren Cloud the approval link a form's confirmation leads to, approval
     * on signup and the Applications card each name the application they
     * approve. A job that rebuilds the event after the decision names the
     * application it kept from when it was queued, so the rebuilt event is
     * judged as the approval was. Null otherwise, such as a status change on
     * the edit screen or a bulk approval, and a reader that needs the
     * application then finds it itself.
     *
     * Callers pass it by name. It comes after `$programIds`.
     */
    public readonly ?int $applicationId;

    /**
     * @param string|null $happeningId See {@see $happeningId}. Null for a fresh one.
     * @param list<int>|null $programIds See {@see $programIds}.
     * @param int|null $applicationId See {@see $applicationId}.
     */
    public function __construct(Collaborator $collaborator, ?string $happeningId = null, ?array $programIds = null, ?int $applicationId = null)
    {
        $this->applicationId = $applicationId;
        $this->collaborator = $collaborator;
        $this->programIds = $programIds;
        $this->happeningId = $happeningId ?? bin2hex(random_bytes(8));
    }

    /**
     * @return Collaborator
     */
    public function getCollaborator(): Collaborator
    {
        return $this->collaborator;
    }

    public static function getId(): string
    {
        return 'collaborator_account_ready';
    }
}