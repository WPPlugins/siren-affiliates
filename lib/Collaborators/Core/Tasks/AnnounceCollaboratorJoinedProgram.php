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
 * The task carries ids only, plus the member who saved, so the join names
 * the person who put them there. A queue worker has no signed-in member.
 * Null means no member acted, or a task queued before the save kept one.
 * The collaborator is read when it runs, so one who was deleted or
 * deactivated since is handled as they stand then.
 *
 * It also carries the happening id its {@see \Siren\Collaborators\Core\Events\CollaboratorJoined}
 * gets (RB1B-9): 16 random hex characters made when the task is built,
 * kept in the payload as `happeningId`, and passed to
 * {@see \Siren\Collaborators\Core\Services\CollaboratorJoins::announceGained()}.
 * The queue tries a failed task again, and a consumer that failed rethrows
 * so it does, so every try raises the same happening and a rule that queued
 * its email on the first try queues nothing new. A payload from before RB1b
 * has none, and reads as the first 16 characters of
 * `sha1("joined-program:{collaboratorId}:{programId}")`, so its tries agree
 * too. Two such payloads for one collaborator and program, such as a join,
 * a removal and a join queued before the release, read the same id and
 * send one email between them. That's accepted (N922).
 *
 * @see \Siren\Collaborators\Service\Handlers\HandleAnnounceCollaboratorJoinedProgram
 * @see \Siren\Collaborators\Core\Services\CollaboratorJoins
 */
final class AnnounceCollaboratorJoinedProgram implements Task
{
    /** The happening every try of this task raises. */
    public readonly string $happeningId;

    public function __construct(
        public readonly int $collaboratorId,
        public readonly int $programId,
        ?string $happeningId = null,
        public readonly ?int $actorId = null
    ) {
        $this->happeningId = $happeningId ?? bin2hex(random_bytes(8));
    }

    public static function getId(): string
    {
        return 'siren_announce_collaborator_joined_program';
    }

    /**
     * @return array{collaboratorId: int, programId: int, happeningId: string, actorId: int|null}
     */
    public function toPayload(): array
    {
        return ['collaboratorId' => $this->collaboratorId, 'programId' => $this->programId, 'happeningId' => $this->happeningId, 'actorId' => $this->actorId];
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

        if (!is_numeric($collaboratorId) || (int) $collaboratorId <= 0 || !is_numeric($programId) || (int) $programId <= 0) {
            throw new TaskCreateFailedException('The announcement of a collaborator joining a program is missing an id.');
        }

        $happeningId = $payload['happeningId'] ?? null;

        // A payload with no usable id (queued before RB1b, or stored with a malformed one) reads the same fixed id on every try.
        if (!is_string($happeningId) || preg_match('/^[0-9a-f]{16}$/', $happeningId) !== 1) {
            $happeningId = substr(sha1('joined-program:' . (int) $collaboratorId . ':' . (int) $programId), 0, 16);
        }

        return new static((int) $collaboratorId, (int) $programId, $happeningId, is_numeric($actorId) && (int) $actorId > 0 ? (int) $actorId : null);
    }
}
