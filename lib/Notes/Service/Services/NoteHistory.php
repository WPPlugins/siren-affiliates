<?php

namespace Siren\Notes\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Datastores\NoteVersion\Interfaces\NoteVersionDatastore;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;
use Siren\Notes\Core\Interfaces\MemberEmailLookup;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Models\NoteSource;
use Siren\Notes\Core\Models\NoteVersion;
use Siren\Notes\Core\Registries\NoteSourceDataResolverRegistry;
use Siren\Notes\Core\Services\NoteSourceReadScope;
use Siren\Notes\Core\Support\HandwrittenNote;
use Siren\Notes\Core\Support\NoteDisplayWords;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Reads the versions of a handwritten note, or of a deleted one from the line
 * its deletion left, newest first.
 *
 * Each version names its member and its records through the lookups a note
 * uses when it is shown, so a member who was removed reads "a member" and a
 * version stores neither a name nor an address. A version that names a record
 * the reader may not read, by the rule the feeds use, comes without its text.
 */
class NoteHistory
{
    private bool $registryInitialised = false;

    public function __construct(
        protected NoteVersionDatastore $versions,
        protected NoteSourceDatastore $noteSources,
        protected NoteSourceReadScope $readScope,
        protected MemberEmailLookup $members,
        protected NoteSourceDataResolverRegistry $records,
        protected EventStrategy $events,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * One page of a note's versions and how many it has. A handwritten note's
     * current text is its newest version. A line left by a deletion has only
     * what was kept.
     *
     * @return array{total: int, versions: list<array{version: int, current: bool, body: string|null, member: string, date: DateTime|null, links: list<array{sourceType: string, sourceId: int, label: string}>}>}
     * @throws DatastoreErrorException
     */
    public function page(Note $note, int $limit, int $offset): array
    {
        $sources = $this->noteSources->getSourcesForNote($note->getId());
        $kept = $this->versions->countOfNote($note->getId());
        $live = HandwrittenNote::is($note);
        $total = $kept + ($live ? 1 : 0);
        $rows = [];

        // The current text comes first, and takes one place of the page.
        if ($live && $offset === 0) {
            $rows[] = [
                'version' => $total,
                'current' => true,
                'body' => (string) $note->getBody(),
                'memberId' => $this->authorIn($sources),
                'date' => $note->getEditedDate() ?? $note->getCreatedDate(),
            ];
        }

        $wanted = $limit - count($rows);
        $skip = max(0, $offset - ($live ? 1 : 0));

        if ($wanted > 0 && $skip < $kept) {
            foreach ($this->versions->ofNote($note->getId(), $wanted, $skip) as $i => $version) {
                $rows[] = [
                    'version' => $kept - $skip - $i,
                    'current' => false,
                    'body' => $version->getBody(),
                    'memberId' => $version->getMemberId(),
                    'date' => $version->getWrittenDate(),
                ];
            }
        }

        return ['total' => $total, 'versions' => $this->shown($rows, $sources, $note->getId())];
    }

    /**
     * @param list<array{version: int, current: bool, body: string, memberId: int|null, date: DateTime|null}> $rows
     * @param array<NoteSource> $sources
     * @return list<array{version: int, current: bool, body: string|null, member: string, date: DateTime|null, links: list<array{sourceType: string, sourceId: int, label: string}>}>
     */
    private function shown(array $rows, array $sources, int $noteId): array
    {
        $emails = $this->emailsOf(array_values(array_filter(array_column($rows, 'memberId'))));
        $labels = [];
        $shown = [];

        foreach ($rows as $row) {
            $tokens = HandwrittenNote::tokensIn($row['body']);
            $readable = $this->readScope->hiddenAmong([$noteId => [...$sources, ...$this->tokenSources($tokens, $noteId)]]) === [];
            $links = [];

            if ($readable) {
                foreach ($tokens as $token) {
                    $key = $token['sourceType'] . ':' . $token['sourceId'];
                    $labels[$key] ??= $this->labelOf($token['sourceType'], $token['sourceId']);
                    $links[] = ['sourceType' => $token['sourceType'], 'sourceId' => $token['sourceId'], 'label' => $labels[$key]];
                }
            }

            $memberId = $row['memberId'];

            $shown[] = [
                'version' => $row['version'],
                'current' => $row['current'],
                'body' => $readable ? $row['body'] : null,
                'member' => NoteDisplayWords::memberWords(null, $memberId !== null, $memberId !== null ? ($emails[$memberId] ?? null) : null) ?? NoteDisplayWords::A_MEMBER,
                'date' => $row['date'],
                'links' => $links,
            ];
        }

        return $shown;
    }

    /**
     * @param list<array{sourceType: string, sourceId: int}> $tokens
     * @return list<NoteSource>
     */
    private function tokenSources(array $tokens, int $noteId): array
    {
        return array_map(static fn(array $token): NoteSource => new NoteSource(0, $noteId, $token['sourceId'], $token['sourceType']), $tokens);
    }

    /**
     * @param array<NoteSource> $sources
     */
    private function authorIn(array $sources): ?int
    {
        foreach ($sources as $source) {
            if ($source->getSourceType() === ActingMember::SOURCE_TYPE) {
                return $source->getSourceId();
            }
        }

        return null;
    }

    private function labelOf(string $type, int $id): string
    {
        if (!$this->registryInitialised) {
            $this->events->broadcast(new NoteSourceDataResolverRegistryInitiated($this->records));
            $this->registryInitialised = true;
        }

        try {
            return HandwrittenNote::labelFor($type, $id, $this->records->resolve($type, $id));
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));

            return HandwrittenNote::fallbackLabel($type, $id);
        }
    }

    /**
     * The addresses of these members. A read that fails finds nobody, so the
     * versions read "a member" and still show.
     *
     * @param list<int> $memberIds
     * @return array<int, string>
     */
    private function emailsOf(array $memberIds): array
    {
        if ($memberIds === []) {
            return [];
        }

        try {
            return $this->members->emailsOfMembers(array_values(array_unique($memberIds)));
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e), 'Could not read the members a note\'s history names.');

            return [];
        }
    }
}
