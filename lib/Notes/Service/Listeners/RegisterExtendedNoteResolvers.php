<?php

namespace Siren\Notes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Datastores\NoteBlueprintProvider;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Datastores\NoteVersion\Interfaces\NoteVersionDatastore;
use Siren\Notes\Core\Events\NoteResolverRegistryInitiated;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Registries\NoteSourceDataResolverRegistry;
use Siren\Notes\Core\Interfaces\MemberEmailLookup;
use Siren\Notes\Core\Support\HandwrittenNote;
use Siren\Notes\Core\Support\NoteDetails;
use Siren\Notes\Core\Support\NoteDisplayWords;
use Siren\Notes\Core\Services\NoteRecordLookups;
use Siren\Notes\Service\Services\HandwrittenNoteAccess;
use Siren\Notes\Service\Services\RecordNames;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Registers extended field resolvers that fetch related entities and render blueprint content.
 *
 * A note stores no personal data. A member it names is a linked record of
 * type `user`, and the address is read from the member lookup when the note is
 * shown. A member who cannot be found reads "a member". See
 * {@see NoteDisplayWords}.
 *
 * Provides these extended fields:
 * - renderedContent: Server-rendered note text via NoteBlueprintProvider
 * - sourceData: The raw key-value data used for blueprint interpolation,
 *   including any details stored with the note ({@see NoteDetails})
 * - sources: The raw note source associations (type + ID)
 *
 * The per-sourceType entity lookups live in {@see NoteSourceDataResolverRegistry}.
 * This keeps the listener's constructor narrow (it only needs the blueprint
 * provider + note sources datastore) and lets modules contribute their own
 * source types without cross-tier coupling — crucially, the 'org' resolver
 * is SaaS-only, so WordPress builds (where {@see \Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore}
 * has no binding) don't try to inject a datastore that isn't there.
 *
 * @see \Siren\Notes\Core\Datastores\NoteBlueprintProvider::processNoteContent()
 */
class RegisterExtendedNoteResolvers implements CanHandle
{
    private bool $sourceDataRegistryInitialised = false;

    public function __construct(
        protected NoteBlueprintProvider $blueprintProvider,
        protected NoteSourceDatastore $noteSourceDatastore,
        protected NoteSourceDataResolverRegistry $sourceDataResolverRegistry,
        protected EventStrategy $events,
        protected LoggerStrategy $logger,
        protected MemberEmailLookup $members,
        protected HandwrittenNoteAccess $access,
        protected ?RecordNames $names = null,
        protected ?NoteRecordLookups $lookups = null,
        protected ?NoteVersionDatastore $versions = null
    ) {
    }

    /**
     * Registers extended field resolvers for notes.
     *
     * Uses closure-based caching to avoid repeated entity lookups across multiple notes.
     * When the caller names the page of notes it is about to show
     * ({@see NoteResolverRegistryInitiated::$page}), the links of every
     * note on the page and the addresses of every member they link are each
     * read in one batch, not once per note. So are the records they link and
     * what the names of sales and conversions need ({@see RecordNames::prime()}).
     *
     * @param NoteResolverRegistryInitiated $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $sourceDataCache = [];
        $entityCache = [];
        /** @var array<int, list<\Siren\Notes\Core\Models\NoteSource>> $linksByNote */
        $linksByNote = [];
        /** @var array<int, string|null> $emails */
        $emails = [];
        $pagePrimed = false;

        /**
         * Reads the links of these notes, and the addresses of the members
         * they link, each in one batch.
         *
         * @param list<Note> $notes
         */
        $prime = function (array $notes) use (&$linksByNote, &$emails): void {
            $ids = [];

            foreach ($notes as $note) {
                if (!isset($linksByNote[$note->getId()])) {
                    $ids[] = $note->getId();
                }
            }

            if ($ids !== []) {
                $grouped = $this->noteSourceDatastore->getSourcesForNotes($ids);

                foreach ($ids as $id) {
                    $linksByNote[$id] = array_values($grouped[$id] ?? []);
                }
            }

            $memberIds = [];
            $idsByType = [];

            foreach ($notes as $note) {
                foreach ($linksByNote[$note->getId()] ?? [] as $source) {
                    $isMember = self::isMemberLink($source->getSourceType());

                    if ($isMember && !array_key_exists($source->getSourceId(), $emails)) {
                        $memberIds[$source->getSourceId()] = $source->getSourceId();
                    } elseif (!$isMember && $source->getSourceType() !== HandwrittenNote::REASON_FOR_SOURCE_TYPE) {
                        $idsByType[$source->getSourceType()][$source->getSourceId()] = $source->getSourceId();
                    }
                }
            }

            $this->primeRecords(array_map('array_values', $idsByType));

            if ($memberIds === []) {
                return;
            }

            $found = $this->emailsOfMembers(array_values($memberIds));

            foreach ($memberIds as $id) {
                $emails[$id] = $found[$id] ?? null;
            }
        };

        /**
         * The links of a note, read with the rest of its page the first time
         * any note of the page asks, and never twice, however many of its
         * fields a request wants.
         *
         * @return list<\Siren\Notes\Core\Models\NoteSource>
         */
        $linksOf = function (Note $note) use (&$linksByNote, &$pagePrimed, $prime, $event): array {
            if (!$pagePrimed) {
                $pagePrimed = true;
                $prime($event->page->notes());
            }

            if (!isset($linksByNote[$note->getId()])) {
                $prime([$note]);
            }

            return $linksByNote[$note->getId()];
        };

        /**
         * Builds the resolved data array for a note from its source associations.
         *
         * @param Note $note
         * @return array<string, mixed>
         */
        $getSourceData = function (Note $note) use (&$sourceDataCache, &$entityCache, &$linksByNote, &$emails, $linksOf): array {
            $this->maybeInitSourceDataRegistry();

            $noteId = $note->getId();

            if (isset($sourceDataCache[$noteId])) {
                return $sourceDataCache[$noteId];
            }

            $linksOf($note);

            $data = [];
            $memberId = null;
            $affectedId = null;

            foreach ($linksByNote[$noteId] as $source) {
                // A member is linked, never copied. Their address is read
                // below, from the page's one batch. So is the address of the
                // member the note is about.
                if ($source->getSourceType() === ActingMember::SOURCE_TYPE) {
                    $memberId ??= $source->getSourceId();

                    continue;
                }

                if ($source->getSourceType() === ActingMember::AFFECTED_SOURCE_TYPE) {
                    $affectedId ??= $source->getSourceId();

                    continue;
                }

                // A reason's tie to its rejection names no record to read.
                if ($source->getSourceType() === HandwrittenNote::REASON_FOR_SOURCE_TYPE) {
                    continue;
                }

                $cacheKey = $source->getSourceType() . ':' . $source->getSourceId();

                if (!isset($entityCache[$cacheKey])) {
                    $entityCache[$cacheKey] = $this->resolveSourceData(
                        $source->getSourceType(),
                        $source->getSourceId()
                    );
                }

                $data = array_merge($data, $entityCache[$cacheKey]);

                // A sale or conversion that is gone still reads by its number.
                if ($entityCache[$cacheKey] === [] && in_array($source->getSourceType(), ['conversion', 'transaction'], true)) {
                    $data[$source->getSourceType() . 'Id'] ??= $source->getSourceId();
                }
            }

            // Details stored with the note fill what no linked record did.
            $details = NoteDetails::detailsOf($note->getContent());
            $data += $details;

            $words = NoteDisplayWords::memberWords($details['memberEmail'] ?? null, $memberId !== null, $memberId !== null ? ($emails[$memberId] ?? null) : null);

            if ($words !== null) {
                $data['memberEmail'] = $words;
            }

            // Only the member's record names them. A note stores no address.
            unset($data['affectedMemberEmail']);

            if ($affectedId !== null && ($emails[$affectedId] ?? null) !== null) {
                $data['affectedMemberEmail'] = $emails[$affectedId];
            }

            // A person whose record is gone reads a neutral phrase.
            $data = NoteDisplayWords::withFallbacks($data, (string) $this->blueprintProvider->getTemplate($note->getContent()));

            $sourceDataCache[$noteId] = $data;

            return $data;
        };

        /**
         * The records a handwritten note links, each with the name it is
         * shown by. Empty for every other note. The author is not a record
         * the note is about, so it is left out.
         *
         * @return list<array{sourceType: string, sourceId: int, label: string}>
         */
        $linksOfHandwritten = function (Note $note) use (&$entityCache, $linksOf): array {
            if (!HandwrittenNote::is($note)) {
                return [];
            }

            $this->maybeInitSourceDataRegistry();
            $links = [];

            foreach ($linksOf($note) as $source) {
                if (self::isMemberLink($source->getSourceType()) || $source->getSourceType() === HandwrittenNote::REASON_FOR_SOURCE_TYPE) {
                    continue;
                }

                $cacheKey = $source->getSourceType() . ':' . $source->getSourceId();

                if (!isset($entityCache[$cacheKey])) {
                    $entityCache[$cacheKey] = $this->resolveSourceData($source->getSourceType(), $source->getSourceId());
                }

                $links[] = [
                    'sourceType' => $source->getSourceType(),
                    'sourceId' => $source->getSourceId(),
                    'label' => HandwrittenNote::labelFor($source->getSourceType(), $source->getSourceId(), $entityCache[$cacheKey]),
                ];
            }

            return $links;
        };

        $event->addResolver('renderedContent', function (Note $note) use ($getSourceData, $linksOfHandwritten): string {
            $data = $getSourceData($note);

            try {
                $line = $this->blueprintProvider->processNoteContent($note->getContent(), $data);

                if (!HandwrittenNote::is($note)) {
                    return $line;
                }

                $labels = [];

                foreach ($linksOfHandwritten($note) as $link) {
                    $labels[$link['sourceType'] . ':' . $link['sourceId']] = $link['label'];
                }

                return $line . ' ' . HandwrittenNote::plain((string) $note->getBody(), $labels);
            } catch (\InvalidArgumentException $e) {
                $this->logger->logException($e);
                return $note->getContent();
            }
        });

        // A note that names how its order ended reads that from its sale, so
        // the feed's template and the rendered text use the same words.
        $event->addResolver('template', function (Note $note) use ($getSourceData): ?string {
            return $this->blueprintProvider->getTemplate($note->getContent(), array_intersect_key($getSourceData($note), ['orderEnd' => true]));
        });

        $event->addResolver('sourceData', function (Note $note) use ($getSourceData): array {
            return $getSourceData($note);
        });

        $event->addResolver('links', $linksOfHandwritten);

        // Whether the signed-in member may change a handwritten note. The
        // screen shows the buttons by this, and each route checks again.
        $authorOf = function (Note $note) use ($linksOf): ?int {
            foreach ($linksOf($note) as $source) {
                if ($source->getSourceType() === ActingMember::SOURCE_TYPE) {
                    return $source->getSourceId();
                }
            }

            return null;
        };
        $event->addResolver('canEdit', fn(Note $note): bool => HandwrittenNote::is($note) && $this->access->mayEditWrittenBy($authorOf($note)));
        $event->addResolver('canDelete', fn(Note $note): bool => HandwrittenNote::is($note) && $this->access->mayDeleteWrittenBy($authorOf($note)));

        // Names the text a handwritten note says now. A save sends back the one
        // it started from, and the route refuses it once the note has changed.
        $event->addResolver('revision', fn(Note $note): ?string => HandwrittenNote::is($note) ? HandwrittenNote::textKey($note) : null);

        // Whether the line a deletion left holds text the member may read.
        // Who may read it is asked once, and which lines hold text once for
        // the whole page.
        $readsDeleted = null;
        $askedForPage = false;
        /** @var array<int, true> $asked */
        $asked = [];
        /** @var array<int, true> $holdingText */
        $holdingText = [];

        $ask = function (array $notes) use (&$asked, &$holdingText): void {
            $holdingText += $this->markersHoldingText(array_values($notes));

            foreach ($notes as $note) {
                $asked[$note->getId()] = true;
            }
        };

        $event->addResolver('canReadDeleted', function (Note $note) use (&$readsDeleted, &$askedForPage, &$asked, &$holdingText, $ask, $event): bool {
            if (!HandwrittenNote::isDeletionLine($note)) {
                return false;
            }

            $readsDeleted ??= $this->access->mayReadDeleted();

            if (!$readsDeleted) {
                return false;
            }

            if (!$askedForPage) {
                $askedForPage = true;
                $ask($event->page->notes());
            }

            if (!isset($asked[$note->getId()])) {
                $ask([$note]);
            }

            return isset($holdingText[$note->getId()]);
        });

        $event->addResolver('sources', function (Note $note) use ($linksOf): array {
            $sources = $linksOf($note);

            return array_map(fn($source) => [
                'sourceType' => $source->getSourceType(),
                'sourceId' => $source->getSourceId(),
            ], $sources);
        });
    }

    /**
     * Which of these notes record a deletion and hold the deleted text. A read
     * that fails finds nothing, so the feed still shows.
     *
     * @param list<Note> $notes
     * @return array<int, true>
     */
    protected function markersHoldingText(array $notes): array
    {
        $markers = [];

        foreach ($notes as $note) {
            if (HandwrittenNote::isDeletionLine($note)) {
                $markers[] = $note->getId();
            }
        }

        if ($markers === [] || $this->versions === null) {
            return [];
        }

        try {
            return array_fill_keys($this->versions->notesWithVersions($markers), true);
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));

            return [];
        }
    }

    /**
     * Whether a link names a member: the one who acted, or the one a note is
     * about. Both are read in the page's one batch of addresses.
     */
    private static function isMemberLink(string $sourceType): bool
    {
        return $sourceType === ActingMember::SOURCE_TYPE || $sourceType === ActingMember::AFFECTED_SOURCE_TYPE;
    }

    /**
     * Resolves a source entity to a flat data array for blueprint interpolation.
     *
     * Dispatches through the source-data resolver registry. Unknown types or
     * failed lookups collapse to [] so a missing associated entity doesn't
     * break the rest of the note's rendering.
     *
     * @return array<string, mixed>
     */
    protected function resolveSourceData(string $sourceType, int $sourceId): array
    {
        try {
            return $this->sourceDataResolverRegistry->resolve($sourceType, $sourceId);
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));
            return [];
        }
    }

    /**
     * Reads the records a page of notes links, one batch for each type, into
     * the datastores' caches. A read that fails is logged, and each note reads
     * its records on its own.
     *
     * @param array<string, list<int>> $idsByType
     */
    protected function primeRecords(array $idsByType): void
    {
        if ($idsByType === []) {
            return;
        }

        try {
            foreach ($idsByType as $type => $ids) {
                // The names read these types below, and a second batch of the
                // same records would only cost more cache commands.
                if ($this->names !== null && in_array($type, ['conversion', 'engagement', 'transaction'], true)) {
                    continue;
                }

                $this->lookups?->datastoreFor($type)?->findMultiple($ids);
            }

            $this->names?->prime($idsByType);
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));
        }
    }

    /**
     * The addresses of members, in one read. A read that fails finds nobody,
     * so the notes read "a member" and still show.
     *
     * @param list<int> $memberIds
     * @return array<int, string>
     */
    protected function emailsOfMembers(array $memberIds): array
    {
        try {
            return $this->members->emailsOfMembers($memberIds);
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e), 'Could not read the members a page of notes links.');

            return [];
        }
    }

    private function maybeInitSourceDataRegistry(): void
    {
        if ($this->sourceDataRegistryInitialised) {
            return;
        }

        $this->events->broadcast(new NoteSourceDataResolverRegistryInitiated($this->sourceDataResolverRegistry));
        $this->sourceDataRegistryInitialised = true;
    }
}
