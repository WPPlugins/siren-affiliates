<?php

namespace Siren\Notes\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;
use Siren\Notes\Core\Registries\NoteSearchRegistry;

/**
 * Runs registered per-domain searchers against a user-provided term and
 * returns the union of note ids they match. Lazy-initialises the registry by
 * broadcasting `NoteSearchRegistryInitiated` the first time it is used.
 */
class NoteSearchService
{
    protected NoteSearchRegistry $registry;
    protected EventStrategy $events;
    private bool $initialised = false;

    public function __construct(NoteSearchRegistry $registry, EventStrategy $events)
    {
        $this->registry = $registry;
        $this->events = $events;
    }

    /**
     * Resolve note ids matching the search term across every registered
     * searcher. Returns a de-duplicated list.
     *
     * @return int[]
     */
    public function searchNoteIds(string $term): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }

        $this->init();

        $ids = [];
        foreach ($this->registry->all() as $searcher) {
            foreach ($searcher($term) as $id) {
                $ids[$id] = true;
            }
        }

        return array_keys($ids);
    }

    private function init(): void
    {
        if ($this->initialised) {
            return;
        }

        $this->events->broadcast(new NoteSearchRegistryInitiated($this->registry));
        $this->initialised = true;
    }
}
