<?php

namespace Siren\Reporting\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * The hourly scan of every organization's connections, which probes only
 * the idle ones.
 *
 * A durable schedule on Siren Cloud dispatches it, and
 * {@see \Siren\Reporting\Service\Handlers\HandleCheckConnectionHealth} walks
 * each org. WordPress runs the same scan from its own cron. Two overlapping
 * ticks collapse to one scan.
 */
final class CheckConnectionHealth implements Task, IsIdempotent
{
    public const ID = 'siren_check_connection_health';

    public function idempotencyKey(): string
    {
        return self::ID;
    }

    public function idempotencyTtlSeconds(): int
    {
        return 1800;
    }

    public static function getId(): string
    {
        return self::ID;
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
