<?php

namespace Siren\Collaborators\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskCreateFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * Announces that one collaborator left one program, after the save that
 * removed them has returned.
 *
 * A program save deletes its dropped collaborators' bindings in one statement
 * and queues one of these for each. The task raises what leaving sets off
 * everywhere else a collaborator is removed from a program, the
 * {@see \Siren\Collaborators\Core\Events\CollaboratorRemovedFromProgram}
 * event that writes the activity note.
 *
 * The task carries ids only, plus the member who saved. A queue worker has no
 * signed-in member, and the note names who removed the collaborator, so the
 * save reads the member and the task keeps it. Null means no member acted.
 *
 * It also keeps the token of the ledger call that removed them, so the leave
 * the task announces is keyed by that call, the same on every retry. A task
 * queued before the save kept a token carries none, and its handler raises
 * only the removal event, as it always did.
 *
 * @see \Siren\Collaborators\Service\Handlers\HandleAnnounceCollaboratorLeftProgram
 * @see AnnounceCollaboratorJoinedProgram
 */
final class AnnounceCollaboratorLeftProgram implements Task
{
    public function __construct(
        public readonly int $collaboratorId,
        public readonly int $programId,
        public readonly ?int $actorId = null,
        public readonly ?string $token = null
    ) {
    }

    public static function getId(): string
    {
        return 'siren_announce_collaborator_left_program';
    }

    /**
     * @return array{collaboratorId: int, programId: int, actorId: int|null, token: string|null}
     */
    public function toPayload(): array
    {
        return ['collaboratorId' => $this->collaboratorId, 'programId' => $this->programId, 'actorId' => $this->actorId, 'token' => $this->token];
    }

    /**
     * @param array<mixed> $payload
     * @throws TaskCreateFailedException When the payload lacks a collaborator or a program.
     */
    public static function fromPayload(array $payload): static
    {
        $collaboratorId = $payload['collaboratorId'] ?? null;
        $programId = $payload['programId'] ?? null;
        $actorId = $payload['actorId'] ?? null;
        $token = $payload['token'] ?? null;

        if (!is_numeric($collaboratorId) || (int) $collaboratorId <= 0 || !is_numeric($programId) || (int) $programId <= 0) {
            throw new TaskCreateFailedException('The announcement of a collaborator leaving a program is missing an id.');
        }

        return new static(
            (int) $collaboratorId,
            (int) $programId,
            is_numeric($actorId) && (int) $actorId > 0 ? (int) $actorId : null,
            is_string($token) && preg_match('/^[0-9a-f]{32}$/', $token) === 1 ? $token : null
        );
    }
}
