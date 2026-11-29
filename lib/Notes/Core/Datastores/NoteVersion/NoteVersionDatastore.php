<?php

namespace Siren\Notes\Core\Datastores\NoteVersion;

use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Notes\Core\Datastores\NoteVersion\Interfaces\NoteVersionDatastore as NoteVersionDatastoreInterface;
use Siren\Notes\Core\Datastores\NoteVersion\Interfaces\NoteVersionDatastoreHandler;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Notes\Core\Exceptions\TextAlreadyReplaced;
use Siren\Notes\Core\Models\NoteVersion;
use Siren\Notes\Core\Support\HandwrittenNote;

class NoteVersionDatastore implements NoteVersionDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    // The decorator traits type their handler as the base interface. This
    // one carries the reads only this store has.
    protected NoteVersionDatastoreHandler $versions;

    public function __construct(NoteVersionDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->versions = $datastoreHandler;
    }

    /** @inheritDoc */
    public function keep(int $noteId, string $body, ?int $memberId, ?string $writtenDate, ?string $replaces = null): void
    {
        try {
            $this->datastoreHandler->create([
                'noteId' => $noteId,
                'body' => $body,
                'memberId' => $memberId,
                'writtenDate' => $writtenDate,
                'replaces' => $replaces,
            ]);
        } catch (DuplicateEntryException $e) {
            // The handler checks the table's unique keys before it writes. The
            // only one a new row can meet is the text it replaces.
            throw new TextAlreadyReplaced('Another edit already replaced this text.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        } catch (DatastoreErrorException $e) {
            // Two saves that pass that check at once meet the index itself.
            if (DuplicateKeyError::matches($e, self::REPLACES_INDEX)) {
                throw new TextAlreadyReplaced('Another edit already replaced this text.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }

            throw $e;
        }
    }

    /** @inheritDoc */
    public function ofNote(int $noteId, ?int $limit = null, int $offset = 0): array
    {
        /** @var list<NoteVersion> $versions */
        $versions = $this->versions->andWhere(
            [['column' => 'noteId', 'operator' => '=', 'value' => $noteId]],
            $limit,
            $offset > 0 ? $offset : null,
            'id',
            'DESC'
        );

        return $versions;
    }

    /** @inheritDoc */
    public function countOfNote(int $noteId): int
    {
        return $this->versions->countAndWhere([['column' => 'noteId', 'operator' => '=', 'value' => $noteId]]);
    }

    /** @inheritDoc */
    public function notesWithVersions(array $noteIds): array
    {
        $noteIds = array_values(array_unique(array_map('intval', $noteIds)));

        if ($noteIds === []) {
            return [];
        }

        return $this->versions->noteIdsWhere([['column' => 'noteId', 'operator' => 'IN', 'value' => $noteIds]]);
    }

    /** @inheritDoc */
    public function naming(string $sourceType, int $sourceId): array
    {
        $token = HandwrittenNote::token($sourceType, $sourceId);

        /** @var list<NoteVersion> $versions */
        $versions = $this->versions->andWhere([
            ['column' => 'body', 'operator' => 'LIKE', 'value' => '%' . addcslashes($token, '%_\\') . '%'],
        ]);

        return array_values(array_filter($versions, static fn(NoteVersion $version): bool => str_contains($version->getBody(), $token)));
    }

    /** @inheritDoc */
    public function eraseOfNotes(array $noteIds): void
    {
        foreach (array_chunk(array_values(array_unique(array_map('intval', $noteIds))), 100) as $chunk) {
            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
            $this->versions->deleteWhere([
                ['column' => 'noteId', 'operator' => 'IN', 'value' => $chunk],
            ]);
        }
    }
}
