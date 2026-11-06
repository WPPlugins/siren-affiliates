<?php

namespace Siren\Notes\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Notes\Core\Events\NoteFeedRegistryInitiated;
use Siren\Notes\Core\Registries\NoteFeedRegistry;

/**
 * Answers which record types a zoomed-out activity feed lists notes from.
 *
 * Every zoomed-out feed lists its own type. A module adds another type to a
 * feed through {@see NoteFeedRegistryInitiated}, which is how notes about the
 * whole workspace reach "Activity for all programs". The registry is filled
 * the first time it is asked.
 */
class NoteFeeds
{
    private bool $initialised = false;

    public function __construct(
        protected NoteFeedRegistry $registry,
        protected EventStrategy $events
    ) {
    }

    /**
     * The types whose notes the zoomed-out feed of `$sourceType` lists, its
     * own type first.
     *
     * @return non-empty-list<string>
     */
    public function typesFor(string $sourceType): array
    {
        if (!$this->initialised) {
            $this->events->broadcast(new NoteFeedRegistryInitiated($this->registry));
            $this->initialised = true;
        }

        return [$sourceType, ...$this->registry->joinedTo($sourceType)];
    }
}
