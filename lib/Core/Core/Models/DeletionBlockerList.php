<?php

namespace Siren\Core\Core\Models;

/**
 * The blockers collected for one delete request, one per key.
 *
 * It exists so the event that carries it can stay readonly while listeners
 * add to it.
 */
final class DeletionBlockerList
{
    /** @var array<string, DeletionBlocker> */
    protected array $blockers = [];

    /**
     * Adds a blocker. A second blocker with the same key replaces the first.
     */
    public function add(DeletionBlocker $blocker): void
    {
        $this->blockers[$blocker->getKey()] = $blocker;
    }

    /**
     * @return DeletionBlocker[]
     */
    public function all(): array
    {
        return array_values($this->blockers);
    }
}
