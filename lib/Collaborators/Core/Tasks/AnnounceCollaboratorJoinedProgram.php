<?php

namespace Siren\Collaborators\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskCreateFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * Announces that one collaborator joined one program, after the save that
 * added them has returned.
 *
 * A program save writes its collaborators' bindings and queues one of these
 * for each collaborator it added. The task raises what joining sets off: the
 * activity note, the `collaborator.joined` webhook and the payout setup
 * email. Those take several queries for each collaborator, so a save that
 * ran them inline held the editor for seconds when it added a few hundred.
 *
 * The task carries ids only. The collaborator is read when it runs, so one
 * who was deleted or deactivated since is handled as they stand then.
 *
 * @see \Siren\Collaborators\Service\Handlers\HandleAnnounceCollaboratorJoinedProgram
 * @see \Siren\Collaborators\Core\Services\CollaboratorJoins
 */
final class AnnounceCollaboratorJoinedProgram implements Task
{
    public function __construct(
        public readonly int $collaboratorId,
        public readonly int $programId
    ) {
    }

    public static function getId(): string
    {
        return 'siren_announce_collaborator_joined_program';
    }

    /**
     * @return array{collaboratorId: int, programId: int}
     */
    public function toPayload(): array
    {
        return ['collaboratorId' => $this->collaboratorId, 'programId' => $this->programId];
    }

    /**
     * @param array<mixed> $payload
     * @throws TaskCreateFailedException When the payload lacks a collaborator or a program.
     */
    public static function fromPayload(array $payload): static
    {
        $collaboratorId = $payload['collaboratorId'] ?? null;
        $programId = $payload['programId'] ?? null;

        if (!is_numeric($collaboratorId) || (int) $collaboratorId <= 0 || !is_numeric($programId) || (int) $programId <= 0) {
            throw new TaskCreateFailedException('The announcement of a collaborator joining a program is missing an id.');
        }

        return new static((int) $collaboratorId, (int) $programId);
    }
}
