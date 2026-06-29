<?php

namespace Siren\Notes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Registries\NoteSearchRegistry;

/**
 * Broadcast when the Notes system is building its search registry.
 *
 * Listeners in each domain (Collaborators, Programs, Orgs, …) register a
 * searcher that knows how to find note ids matching a free-text term for
 * their own entity type. The Notes system never joins against the other
 * domains' tables directly — the per-domain listeners own that logic.
 */
class NoteSearchRegistryInitiated implements Event
{
    public function __construct(protected readonly NoteSearchRegistry $registry)
    {
    }

    /**
     * Register a searcher for a source type.
     *
     * @param string                   $sourceType  e.g. 'collaborator', 'program'.
     * @param callable(string): int[]  $searcher    Receives the search term, returns matching note ids.
     */
    public function addSearcher(string $sourceType, callable $searcher): void
    {
        $this->registry->set($sourceType, $searcher);
    }

    public function deleteSearcher(string $sourceType): void
    {
        $this->registry->delete($sourceType);
    }

    public static function getId(): string
    {
        return 'note_search_registry_initiated';
    }
}
