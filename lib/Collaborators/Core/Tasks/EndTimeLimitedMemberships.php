<?php

namespace Siren\Collaborators\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * Siren Cloud's hourly time limit run, in every org.
 *
 * WordPress runs the same run from wp-cron through
 * {@see \Siren\Collaborators\Service\Executors\EndTimeLimitedMembershipsJobExecutor}.
 * Siren Cloud has no wp-cron, so a durable schedule
 * ({@see \Siren\SaaS\Collaborators\MembershipTimeLimitsSchedule}) dispatches
 * this task and
 * {@see \Siren\Collaborators\Service\Handlers\HandleEndTimeLimitedMemberships}
 * walks each org. A connected WordPress site's records live in Siren Cloud,
 * so this is the run that ends their time limits.
 *
 * Idempotent within a short window, so two overlapping ticks collapse to
 * one run.
 */
final class EndTimeLimitedMemberships implements Task, IsIdempotent
{
    public function idempotencyKey(): string
    {
        return 'siren_end_time_limited_memberships';
    }

    public function idempotencyTtlSeconds(): int
    {
        return 120;
    }

    public static function getId(): string
    {
        return 'siren_end_time_limited_memberships';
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
