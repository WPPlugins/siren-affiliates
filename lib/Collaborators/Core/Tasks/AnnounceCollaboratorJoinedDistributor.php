<?php

namespace Siren\Collaborators\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskCreateFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * Announces that one collaborator joined one distributor, after the save
 * that added them has returned.
 *
 * A distributor's member list queues one of these for each collaborator its
 * save added, as a program's member list does, so what joining sets off runs
 * after the request and a failure of one announcement cannot lose another.
 *
 * The task carries ids only, plus the member who saved, so the join names
 * the person who put them there. A queue worker has no signed-in member.
 * Null means no member acted.
 *
 * It also carries the happening id its {@see \Siren\Collaborators\Core\Events\CollaboratorJoined}
 * gets, as {@see AnnounceCollaboratorJoinedProgram} does (RB1B-9): 16
 * random hex characters made when the task is built, kept in the payload
 * as `happeningId`, and passed to
 * {@see \Siren\Collaborators\Core\Services\CollaboratorJoins::announceGained()}.
 * So every try the queue makes raises the same happening, and a rule that
 * queued its email on the first try queues nothing new. A payload with no
 * usable id reads as the first 16 characters of
 * `sha1("joined-distributor:{collaboratorId}:{distributorId}")`, so its
 * tries agree too.
 *
 * @see \Siren\Collaborators\Service\Handlers\HandleAnnounceCollaboratorJoinedDistributor
 * @see AnnounceCollaboratorJoinedProgram
 */
final class AnnounceCollaboratorJoinedDistributor implements Task
{
    /** The happening every try of this task raises. */
    public readonly string $happeningId;

    public function __construct(
        public readonly int $collaboratorId,
        public readonly int $distributorId,
        public readonly ?int $actorId = null,
        ?string $happeningId = null
    ) {
        $this->happeningId = $happeningId ?? bin2hex(random_bytes(8));
    }

    public static function getId(): string
    {
        return 'siren_announce_collaborator_joined_distributor';
    }

    /**
     * @return array{collaboratorId: int, distributorId: int, happeningId: string, actorId: int|null}
     */
    public function toPayload(): array
    {
        return ['collaboratorId' => $this->collaboratorId, 'distributorId' => $this->distributorId, 'happeningId' => $this->happeningId, 'actorId' => $this->actorId];
    }

    /**
     * @param array<mixed> $payload
     * @throws TaskCreateFailedException When the payload lacks a collaborator or a distributor.
     */
    public static function fromPayload(array $payload): static
    {
        $collaboratorId = $payload['collaboratorId'] ?? null;
        $distributorId = $payload['distributorId'] ?? null;
        $actorId = $payload['actorId'] ?? null;

        if (!is_numeric($collaboratorId) || (int) $collaboratorId <= 0 || !is_numeric($distributorId) || (int) $distributorId <= 0) {
            throw new TaskCreateFailedException('The announcement of a collaborator joining a distributor is missing an id.');
        }

        $happeningId = $payload['happeningId'] ?? null;

        // A payload with no usable id reads the same fixed id on every try.
        if (!is_string($happeningId) || preg_match('/^[0-9a-f]{16}$/', $happeningId) !== 1) {
            $happeningId = substr(sha1('joined-distributor:' . (int) $collaboratorId . ':' . (int) $distributorId), 0, 16);
        }

        return new static((int) $collaboratorId, (int) $distributorId, is_numeric($actorId) && (int) $actorId > 0 ? (int) $actorId : null, $happeningId);
    }
}
