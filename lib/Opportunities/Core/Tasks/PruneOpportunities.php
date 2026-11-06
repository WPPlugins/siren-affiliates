<?php

namespace Siren\Opportunities\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

final class PruneOpportunities implements Task, IsIdempotent
{
    public function idempotencyKey(): string { return self::getId(); }
    public function idempotencyTtlSeconds(): int { return 3600; }
    public static function getId(): string { return 'siren_prune_opportunities'; }
    /** @return array<string, mixed> */
    public function toPayload(): array { return []; }
    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): static { return new static(); }
}
