<?php

namespace Siren\Collaborators\Core\Models;

/**
 * What a feature reports after running a collaborator bulk action it added:
 * how many records it changed, and the membership changes its ledger calls
 * made. Empty until a feature runs the action.
 */
final class BulkActionOutcome
{
    private ?int $affected = null;

    /** @var list<MembershipChange> */
    private array $changes = [];

    public function record(int $affected): void
    {
        $this->affected = $affected;
    }

    public function wasRecorded(): bool
    {
        return $this->affected !== null;
    }

    public function getAffected(): int
    {
        return $this->affected ?? 0;
    }

    /**
     * Keeps one change a ledger call made. Recording a change says nothing
     * about the affected count, which the feature reports on its own.
     */
    public function recordChange(MembershipChange $change): void
    {
        $this->changes[] = $change;
    }

    /**
     * @return list<MembershipChange> In the order they were recorded.
     */
    public function getChanges(): array
    {
        return $this->changes;
    }
}
