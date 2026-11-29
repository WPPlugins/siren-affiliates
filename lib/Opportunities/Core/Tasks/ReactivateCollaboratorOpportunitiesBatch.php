<?php

namespace Siren\Opportunities\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * Runs one batch of the job that sets back the opportunities the old
 * sign-in rule set aside for collaborators. See
 * {@see \Siren\Opportunities\Service\Services\CollaboratorReactivation}.
 *
 * The round sets the idempotency key apart, so a repeated dispatch of one
 * batch is dropped while the next batch is not.
 */
final class ReactivateCollaboratorOpportunitiesBatch implements Task, IsIdempotent
{
    public function __construct(private readonly int $round = 0)
    {
    }

    public function getRound(): int
    {
        return $this->round;
    }

    public function idempotencyKey(): string
    {
        return self::getId() . ':' . $this->round;
    }

    public function idempotencyTtlSeconds(): int
    {
        return 300;
    }

    public static function getId(): string
    {
        return 'siren_reactivate_collaborator_opportunities';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return ['round' => $this->round];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): static
    {
        $round = $payload['round'] ?? 0;

        return new static(is_int($round) && $round >= 0 ? $round : 0);
    }
}
