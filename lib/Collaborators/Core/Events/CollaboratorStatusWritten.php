<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired after a write through the collaborators datastore changed a
 * collaborator's status, with the status they held before and the one they
 * hold now.
 *
 * Every way a status is written raises it: a declined application, a
 * manager's edit, a bulk action, the API, a restore from the trash and a
 * move. A write that sets the status a person already held raises nothing.
 * The status before is null when it could not be read. The datastore's own
 * `RecordUpdated` carries only what was written, so a listener that must know
 * where a person came from listens to this.
 *
 * Bulk actions raise {@see CollaboratorStatusChanged} as well, which names who
 * asked, for activity notes.
 */
final class CollaboratorStatusWritten implements Event
{
    public function __construct(
        protected readonly int $collaboratorId,
        protected readonly ?string $from,
        protected readonly string $to
    ) {
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    /** The status before the write, or null when it could not be read. */
    public function getFrom(): ?string
    {
        return $this->from;
    }

    public function getTo(): string
    {
        return $this->to;
    }

    public static function getId(): string
    {
        return 'siren_collaborator_status_written';
    }
}
