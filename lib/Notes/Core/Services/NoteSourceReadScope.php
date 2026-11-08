<?php

namespace Siren\Notes\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Events\NoteSourceReadScopeRegistryInitiated;
use Siren\Notes\Core\Registries\NoteSourceReadScopeRegistry;

/**
 * Answers which records of a sourceType the current request may read the
 * activity feed of.
 *
 * Most types answer "all of them", and their feeds are unchanged. A module
 * whose records are visible to only some members, such as Properties, limits
 * its own type through {@see NoteSourceReadScopeRegistryInitiated}. A note
 * linked to a record the request cannot read is left out of every feed
 * ({@see hiddenNoteIds()}). The registry is filled the first time it is asked.
 */
class NoteSourceReadScope
{
    private bool $initialised = false;

    public function __construct(
        protected NoteSourceReadScopeRegistry $registry,
        protected EventStrategy $events
    ) {
    }

    /**
     * The ids of the type the request may read, or null when it may read all.
     *
     * @return int[]|null
     */
    public function readableIds(string $sourceType): ?array
    {
        $this->init();

        return $this->registry->readableIds($sourceType);
    }

    /**
     * Whether the request may read the feed of one record.
     */
    public function mayRead(string $sourceType, int $sourceId): bool
    {
        $readable = $this->readableIds($sourceType);

        return $readable === null || in_array($sourceId, $readable, true);
    }

    /**
     * The notes the request may not read in any feed: those linked to a
     * record of a scoped type that it cannot read and to no record of that
     * type that it can.
     *
     * A note names every record it is linked to, such as a program added to a
     * Property, so a member who cannot reach that Property must not read the
     * note from the program's feed, a collaborator's or a zoomed-out feed
     * either.
     *
     * @return list<int>
     */
    public function hiddenNoteIds(NoteSourceDatastore $sources): array
    {
        $this->init();
        $hidden = [];

        foreach ($this->registry->types() as $sourceType) {
            $readable = $this->registry->readableIds($sourceType);

            if ($readable === null) {
                continue;
            }

            $linked = array_map('intval', $sources->getNoteIdsForType($sourceType));
            $allowed = $readable === [] ? [] : array_map('intval', $sources->getNoteIdsForSources($readable, $sourceType));

            foreach (array_diff($linked, $allowed) as $noteId) {
                $hidden[$noteId] = $noteId;
            }
        }

        return array_values($hidden);
    }

    /**
     * Which of these notes the request may not read, given each note's links.
     *
     * The same rule as {@see hiddenNoteIds()}, for a few notes whose links
     * are already read, so a caller that shows only some notes does not read
     * every link of a scoped type to ask.
     *
     * @param array<int, array<\Siren\Notes\Core\Models\NoteSource>> $sourcesByNote The links of each note, by note id.
     * @return list<int>
     */
    public function hiddenAmong(array $sourcesByNote): array
    {
        $this->init();
        $hidden = [];

        foreach ($this->registry->types() as $sourceType) {
            $readable = $this->registry->readableIds($sourceType);

            if ($readable === null) {
                continue;
            }

            foreach ($sourcesByNote as $noteId => $sources) {
                $linked = false;
                $allowed = false;

                foreach ($sources as $source) {
                    if ($source->getSourceType() !== $sourceType) {
                        continue;
                    }

                    $linked = true;
                    $allowed = $allowed || in_array($source->getSourceId(), $readable, true);
                }

                if ($linked && !$allowed) {
                    $hidden[$noteId] = $noteId;
                }
            }
        }

        return array_values($hidden);
    }

    private function init(): void
    {
        if ($this->initialised) {
            return;
        }

        $this->events->broadcast(new NoteSourceReadScopeRegistryInitiated($this->registry));
        $this->initialised = true;
    }
}
