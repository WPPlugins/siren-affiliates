<?php

namespace Siren\Programs\Core\Exceptions;

/**
 * Another request holds the collaborator group, and waiting for it ran out.
 * Nothing of this request was read or written.
 *
 * Every route that takes the group lock answers it with 409 and context
 * `['type' => 'GROUP_BUSY', 'groupId' => <id>]`: the two group routes and
 * the program create and update. ProgramBulkAction skips the program and
 * lists it under `busy`, as for a held program.
 *
 * @see \Siren\Programs\Core\Interfaces\CollaboratorGroupSaveLock
 */
class CollaboratorGroupBusyException extends \RuntimeException
{
    public function __construct(string $message, protected int $groupId, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function getGroupId(): int
    {
        return $this->groupId;
    }
}
