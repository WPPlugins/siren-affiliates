<?php

namespace Siren\Notes\Core\Registries;

/**
 * Which other record types a zoomed-out activity feed lists notes from.
 *
 * A zoomed-out feed, such as "Activity for all programs", lists every note
 * linked to any record of its own type. A module can add another type to it,
 * so that notes about the whole workspace, such as an organization being
 * renamed or a store being added, show there too. A feed with no entry lists
 * its own type only, exactly as before. A single record's feed never changes.
 *
 * @see \Siren\Notes\Core\Services\NoteFeeds
 */
class NoteFeedRegistry
{
    /** @var array<string, array<string, true>> */
    protected array $joined = [];

    /**
     * Lists notes linked to `$sourceType` in the zoomed-out feed of `$feed`.
     */
    public function add(string $feed, string $sourceType): void
    {
        if ($sourceType === $feed) {
            return;
        }

        $this->joined[$feed][$sourceType] = true;
    }

    /**
     * The other types the zoomed-out feed of `$feed` lists notes from.
     *
     * @return list<string>
     */
    public function joinedTo(string $feed): array
    {
        return array_keys($this->joined[$feed] ?? []);
    }
}
