<?php

namespace Siren\Notes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Registries\NoteFeedRegistry;

/**
 * Broadcast the first time a zoomed-out activity feed is read. A module whose
 * notes belong in another type's zoomed-out feed calls {@see addToFeed()}.
 *
 * @see \Siren\Notes\Core\Services\NoteFeeds
 */
final class NoteFeedRegistryInitiated implements Event
{
    public function __construct(protected readonly NoteFeedRegistry $registry)
    {
    }

    /**
     * Lists notes linked to any record of `$sourceType` in the zoomed-out
     * feed of `$feed` as well.
     */
    public function addToFeed(string $feed, string $sourceType): void
    {
        $this->registry->add($feed, $sourceType);
    }

    public static function getId(): string
    {
        return 'note_feed_registry_initiated';
    }
}
