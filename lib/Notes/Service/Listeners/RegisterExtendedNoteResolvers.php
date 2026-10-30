<?php

namespace Siren\Notes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Datastores\NoteBlueprintProvider;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Events\NoteResolverRegistryInitiated;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Registries\NoteSourceDataResolverRegistry;
use Siren\Notes\Core\Support\NoteDetails;

/**
 * Registers extended field resolvers that fetch related entities and render blueprint content.
 *
 * Provides three extended fields:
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
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Registers extended field resolvers for notes.
     *
     * Uses closure-based caching to avoid repeated entity lookups across multiple notes.
     *
     * @param NoteResolverRegistryInitiated $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $sourceDataCache = [];
        $entityCache = [];

        /**
         * Builds the resolved data array for a note from its source associations.
         *
         * @param Note $note
         * @return array<string, mixed>
         */
        $getSourceData = function (Note $note) use (&$sourceDataCache, &$entityCache): array {
            $this->maybeInitSourceDataRegistry();

            $noteId = $note->getId();

            if (isset($sourceDataCache[$noteId])) {
                return $sourceDataCache[$noteId];
            }

            $sources = $this->noteSourceDatastore->getSourcesForNote($noteId);
            $data = [];

            foreach ($sources as $source) {
                $cacheKey = $source->getSourceType() . ':' . $source->getSourceId();

                if (!isset($entityCache[$cacheKey])) {
                    $entityCache[$cacheKey] = $this->resolveSourceData(
                        $source->getSourceType(),
                        $source->getSourceId()
                    );
                }

                $data = array_merge($data, $entityCache[$cacheKey]);
            }

            // Details stored with the note fill what no linked record did.
            $data += NoteDetails::detailsOf($note->getContent());

            $sourceDataCache[$noteId] = $data;

            return $data;
        };

        $event->addResolver('renderedContent', function (Note $note) use ($getSourceData): string {
            $data = $getSourceData($note);

            try {
                return $this->blueprintProvider->processNoteContent($note->getContent(), $data);
            } catch (\InvalidArgumentException $e) {
                $this->logger->logException($e);
                return $note->getContent();
            }
        });

        $event->addResolver('template', function (Note $note): ?string {
            return $this->blueprintProvider->getTemplate($note->getContent());
        });

        $event->addResolver('sourceData', function (Note $note) use ($getSourceData): array {
            return $getSourceData($note);
        });

        $event->addResolver('sources', function (Note $note): array {
            $sources = $this->noteSourceDatastore->getSourcesForNote($note->getId());

            return array_map(fn($source) => [
                'sourceType' => $source->getSourceType(),
                'sourceId' => $source->getSourceId(),
            ], $sources);
        });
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

    private function maybeInitSourceDataRegistry(): void
    {
        if ($this->sourceDataRegistryInitialised) {
            return;
        }

        $this->events->broadcast(new NoteSourceDataResolverRegistryInitiated($this->sourceDataResolverRegistry));
        $this->sourceDataRegistryInitialised = true;
    }
}
