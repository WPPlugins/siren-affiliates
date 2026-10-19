<?php

namespace Siren\Collaborators\Core\Models;

/**
 * What a feature reports after running a collaborator bulk action it added:
 * how many records it changed. Empty until a feature runs the action.
 */
final class BulkActionOutcome
{
    private ?int $affected = null;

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
}
