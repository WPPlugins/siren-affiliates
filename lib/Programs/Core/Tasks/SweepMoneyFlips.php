<?php

namespace Siren\Programs\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * Raises the money flips this org still owes: the claims whose raise is due
 * again, and one batch of its oldest open sweep (docs/architecture/portal-money-orgs.md,
 * "The flip event").
 *
 * The task carries nothing. The queue stamps the org it was queued in and
 * runs it there, so one org's sweep never reads another's. Each run does one
 * batch and queues the next while work is due, so no single run is long.
 *
 * @see \Siren\Programs\Service\Handlers\HandleSweepMoneyFlips
 * @see \Siren\Programs\Core\Services\MoneyFlips::sweep()
 */
final class SweepMoneyFlips implements Task
{
    public static function getId(): string
    {
        return 'siren_sweep_money_flips';
    }

    /**
     * @return array<string, never>
     */
    public function toPayload(): array
    {
        return [];
    }

    /**
     * @param array<mixed> $payload
     */
    public static function fromPayload(array $payload): static
    {
        return new static();
    }
}
