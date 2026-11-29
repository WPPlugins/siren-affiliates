<?php

namespace Siren\Collaborators\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskCreateFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * Announces that one collaborator left one distributor, after the save that
 * removed them has returned.
 *
 * A distributor's member list queues one of these for each collaborator its
 * save removed, as a program's member list does. Working out what the person
 * truly left takes two or three reads each, so they run here, one task per
 * person, and a read that fails is retried alone.
 *
 * The task carries ids only, plus the member who saved and the token of the
 * ledger call that removed them, so the leave it announces is keyed by that
 * call, the same on every retry.
 *
 * @see \Siren\Collaborators\Service\Handlers\HandleAnnounceCollaboratorLeftDistributor
 * @see AnnounceCollaboratorLeftProgram
 */
final class AnnounceCollaboratorLeftDistributor implements Task
{
    public function __construct(
        public readonly int $collaboratorId,
        public readonly int $distributorId,
        public readonly ?int $actorId,
        public readonly string $token
    ) {
    }

    public static function getId(): string
    {
        return 'siren_announce_collaborator_left_distributor';
    }

    /**
     * @return array{collaboratorId: int, distributorId: int, actorId: int|null, token: string}
     */
    public function toPayload(): array
    {
        return ['collaboratorId' => $this->collaboratorId, 'distributorId' => $this->distributorId, 'actorId' => $this->actorId, 'token' => $this->token];
    }

    /**
     * @param array<mixed> $payload
     * @throws TaskCreateFailedException When the payload lacks a collaborator, a distributor or the removal's token.
     */
    public static function fromPayload(array $payload): static
    {
        $collaboratorId = $payload['collaboratorId'] ?? null;
        $distributorId = $payload['distributorId'] ?? null;
        $actorId = $payload['actorId'] ?? null;
        $token = $payload['token'] ?? null;

        if (!is_numeric($collaboratorId) || (int) $collaboratorId <= 0 || !is_numeric($distributorId) || (int) $distributorId <= 0) {
            throw new TaskCreateFailedException('The announcement of a collaborator leaving a distributor is missing an id.');
        }

        if (!is_string($token) || preg_match('/^[0-9a-f]{32}$/', $token) !== 1) {
            throw new TaskCreateFailedException('The announcement of a collaborator leaving a distributor is missing the removal\'s token.');
        }

        return new static((int) $collaboratorId, (int) $distributorId, is_numeric($actorId) && (int) $actorId > 0 ? (int) $actorId : null, $token);
    }
}
