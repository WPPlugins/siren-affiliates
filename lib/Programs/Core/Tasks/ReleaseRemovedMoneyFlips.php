<?php

namespace Siren\Programs\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * Releases the money flip claims of collaborators a membership removal took
 * out of a place that pays money, when they no longer answer yes (packet
 * S15-J1). The membership ledger's money flip queues it, so the removal
 * itself reads no one's answer, however many it removes.
 *
 * It carries the removed collaborators' ids. The queue stamps the org it was
 * queued in and runs it there.
 *
 * @see \Siren\Programs\Service\Handlers\HandleReleaseRemovedMoneyFlips
 * @see \Siren\Programs\Core\Services\MoneyFlipMembershipObserver
 */
final class ReleaseRemovedMoneyFlips implements Task
{
    /**
     * @param list<int> $collaboratorIds
     */
    public function __construct(public readonly array $collaboratorIds)
    {
    }

    public static function getId(): string
    {
        return 'siren_release_removed_money_flips';
    }

    /**
     * @return array{collaboratorIds: list<int>}
     */
    public function toPayload(): array
    {
        return ['collaboratorIds' => $this->collaboratorIds];
    }

    /**
     * @param array<mixed> $payload
     */
    public static function fromPayload(array $payload): static
    {
        $ids = is_array($payload['collaboratorIds'] ?? null) ? $payload['collaboratorIds'] : [];

        return new static(array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }
}
