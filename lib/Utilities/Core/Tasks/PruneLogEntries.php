<?php

namespace Siren\Utilities\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * The daily sweep that removes old log entries, in every org.
 *
 * A durable schedule on Siren Cloud dispatches it, and
 * {@see \Siren\Utilities\Service\Handlers\HandlePruneLogEntries} walks each
 * org. Idempotent within a short window, so two overlapping ticks collapse to
 * one sweep. Pruning is safe to repeat in any case.
 */
final class PruneLogEntries implements Task, IsIdempotent
{
    public function idempotencyKey(): string
    {
        return 'siren_prune_log_entries';
    }

    public function idempotencyTtlSeconds(): int
    {
        return 3600;
    }

    public static function getId(): string
    {
        return 'siren_prune_log_entries';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return [];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): static
    {
        return new static();
    }
}
