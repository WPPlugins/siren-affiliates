<?php

namespace Siren\Notes\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Interfaces\MemberEmailLookup;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Support\StoredMemberAddress;

/**
 * Takes the member addresses out of the notes that still store one.
 *
 * It works on the notes of the current tenant: all of them on WordPress, and
 * the org in context on Siren Cloud. The notes that carry a `memberEmail`
 * detail are read a batch at a time from the lowest id up, so a large table
 * is never read whole. Each one that holds an address is rewritten the way the
 * current writer stores it ({@see StoredMemberAddress}). A note that holds
 * none is never written, which makes a second run find nothing to change.
 *
 * An older note that linked no member shows its stored address. So that it
 * reads the same afterward, it is linked to the member who holds that address,
 * as a note written now is, and the feed reads their live address. A note
 * whose address nobody holds any more reads "a member". A note that could not
 * be linked or written keeps its address until the next run.
 */
class StoredMemberAddressCleanup
{
    /** Notes read at once. */
    public const BATCH = 200;

    /** The source type a note links the member who acted under, as {@see \Siren\Notes\Service\Support\ActingMember::SOURCE_TYPE}. */
    private const MEMBER_SOURCE_TYPE = 'user';

    /** The notes that store the detail, whatever it holds. */
    private const MATCHES = '%memberEmail=%';

    /** How many notes the last run could not finish. */
    private int $failures = 0;

    public function __construct(
        protected NoteDatastore $notes,
        protected NoteSourceDatastore $sources,
        protected MemberEmailLookup $members,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @return int How many notes lost an address.
     * @throws DatastoreErrorException When the notes cannot be read.
     */
    public function run(): int
    {
        $this->failures = 0;
        $changed = 0;
        $after = 0;

        do {
            /** @var list<Note> $batch */
            $batch = array_values(array_filter(
                $this->notes->andWhere([
                    ['column' => 'content', 'operator' => 'LIKE', 'value' => self::MATCHES],
                    ['column' => 'id', 'operator' => '>', 'value' => $after],
                ], self::BATCH, null, 'id', 'ASC'),
                static fn($note): bool => $note instanceof Note
            ));

            if ($batch === []) {
                break;
            }

            $changed += $this->clean($batch);
            $after = $batch[count($batch) - 1]->getId();
        } while (count($batch) === self::BATCH);

        if ($this->failures > 0) {
            $this->logger->warning(sprintf('Could not take the member address out of %d notes. The next run tries them again.', $this->failures));
        }

        return $changed;
    }

    /**
     * How many notes the last run left with their address.
     */
    public function failures(): int
    {
        return $this->failures;
    }

    /**
     * @param list<Note> $batch
     * @return int How many of these notes lost an address.
     * @phpstan-impure
     */
    protected function clean(array $batch): int
    {
        /** @var array<int, array{Note, string}> $holding */
        $holding = [];

        foreach ($batch as $note) {
            $address = StoredMemberAddress::in($note->getContent());

            if ($address !== null) {
                $holding[$note->getId()] = [$note, $address];
            }
        }

        if ($holding === []) {
            return 0;
        }

        $unlinked = $this->unlinked(array_keys($holding));
        $members = $this->membersByAddress(array_map(static fn(int $id): string => $holding[$id][1], $unlinked));
        $changed = 0;

        foreach ($holding as $id => [$note, $address]) {
            try {
                $memberId = in_array($id, $unlinked, true) ? ($members[strtolower($address)] ?? null) : null;

                if ($memberId !== null) {
                    $this->sources->create(['noteId' => $id, 'sourceId' => $memberId, 'sourceType' => self::MEMBER_SOURCE_TYPE]);
                }

                $this->notes->update($id, ['content' => StoredMemberAddress::without($note->getContent())]);
                $changed++;
            } catch (DatastoreErrorException $e) {
                $this->failures++;
                $this->logger->logException($e);
            }
        }

        return $changed;
    }

    /**
     * The notes among these that link no member who acted.
     *
     * @param list<int> $noteIds
     * @return list<int>
     */
    private function unlinked(array $noteIds): array
    {
        $links = $this->sources->getSourcesForNotes($noteIds);
        $unlinked = [];

        foreach ($noteIds as $id) {
            $linked = false;

            foreach ($links[$id] ?? [] as $source) {
                if ($source->getSourceType() === self::MEMBER_SOURCE_TYPE) {
                    $linked = true;
                    break;
                }
            }

            if (!$linked) {
                $unlinked[] = $id;
            }
        }

        return $unlinked;
    }

    /**
     * The members who hold these addresses, in one read.
     *
     * @param list<string> $addresses
     * @return array<string, int> The member's id by lower case address.
     */
    private function membersByAddress(array $addresses): array
    {
        $distinct = [];

        foreach ($addresses as $address) {
            $distinct[strtolower($address)] ??= $address;
        }

        if ($distinct === []) {
            return [];
        }

        try {
            return $this->members->idsOfEmails(array_values($distinct));
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));

            return [];
        }
    }
}
