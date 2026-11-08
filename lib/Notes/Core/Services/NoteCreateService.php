<?php

namespace Siren\Notes\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Notes\Core\Datastores\Note\NoteDatastore;
use Siren\Notes\Core\Datastores\NoteBlueprintProvider;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Models\Note as Note;
use Siren\Notes\Core\Support\HandwrittenNote;
use Siren\Notes\Core\Support\NoteDetails;

class NoteCreateService
{
    protected NoteBlueprintProvider $provider;

    protected NoteDatastore $notes;
    protected NoteSourceDatastore $noteSources;

    protected LoggerStrategy $logger;

    protected HistoricalWriteScope $historicalScope;

    public function __construct(
        NoteBlueprintProvider $provider,
        NoteDatastore       $notes,
        NoteSourceDatastore $noteSources,
        LoggerStrategy     $logger,
        HistoricalWriteScope $historicalScope
    )
    {
        $this->historicalScope = $historicalScope;
        $this->provider = $provider;
        $this->notes = $notes;
        $this->noteSources = $noteSources;
        $this->logger = $logger;
    }

    /**
     * Creates a new note with the specified key and creation metadata, then associates it with the provided sources.
     *
     * @param string $key The note content key or identifier.
     * @param string $creationSource The source type that initiated note creation.
     * @param int $creationSourceId The identifier of the creation source.
     * @param array $sources Optional array of source associations, each containing 'sourceId' and 'sourceType' keys.
     * @param array<string, scalar|null> $details Words the note's template needs that no linked record holds,
     *                                           such as an integration's name. Never a secret, token or key.
     * @return Note|null The created Note instance, or null when nothing was written because a
     *                   {@see HistoricalWriteScope} is active.
     * @see NoteDetails
     * @see NoteDatastore::create()
     * @see NoteSourceDatastore::create()
     */
    public function createNote(
        string $key,
        string $creationSource,
        int    $creationSourceId,
        array  $sources = [],
        array  $details = []
    ): ?Note
    {
        // A historical write never gets a note dated today.
        if ($this->historicalScope->isActive()) {
            return null;
        }

        // Create the note.
        /** @var Note $note */
        $note = $this->notes->create([
            'content' => NoteDetails::compose($key, $details),
            'creationSource' => $creationSource,
            'creationSourceId' => $creationSourceId,
        ]);

        // Associate with sources.
        foreach ($sources as $source) {
            try {
                $this->noteSources->create([
                    'noteId' => $note->getId(),
                    'sourceId' => Arr::get($source, 'sourceId', 0),
                    'sourceType' => Arr::get($source, 'sourceType', ''),
                ]);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        return $note;
    }

    /**
     * Writes a note a member wrote by hand, and links it to the records it is about.
     *
     * Unlike {@see createNote()}, a link that cannot be written is not skipped.
     * The error goes to the caller, who runs this in a unit of work so a
     * note never exists without the links that put it in a feed.
     *
     * @param string $body What the member wrote, with any records named as `{type:id}`.
     * @param string $creationSource The type of the record the member wrote it on.
     * @param int $creationSourceId The id of the record the member wrote it on.
     * @param list<array{sourceId: int, sourceType: string}> $sources Every record the note links, the author included.
     * @return Note|null The new note, or null when nothing was written because a
     *                   {@see HistoricalWriteScope} is active.
     * @throws DatastoreErrorException
     * @see HandwrittenNote
     */
    public function createHandwrittenNote(string $body, string $creationSource, int $creationSourceId, array $sources): ?Note
    {
        if ($this->historicalScope->isActive()) {
            return null;
        }

        /** @var Note $note */
        $note = $this->notes->create([
            'content' => HandwrittenNote::KEY,
            'body' => $body,
            'creationSource' => $creationSource,
            'creationSourceId' => $creationSourceId,
        ]);

        foreach ($sources as $source) {
            $this->noteSources->create([
                'noteId' => $note->getId(),
                'sourceId' => $source['sourceId'],
                'sourceType' => $source['sourceType'],
            ]);
        }

        return $note;
    }

    /**
     * Generate the note content dynamically using the registry.
     */
    private function getNoteContent(Note $note, array $data): string
    {
        $key = $note->getContent();

        return $this->provider->processNoteContent($key, $data);
    }
}