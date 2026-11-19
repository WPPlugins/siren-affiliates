<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\StoreRecords\Core\Support\Rows;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\StoreRecords\Core\Exceptions\MergeConflictException;
use Siren\StoreRecords\Core\Exceptions\MergeRefusedException;
use Siren\StoreRecords\Core\Exceptions\RecordNotReachableException;
use Siren\StoreRecords\Core\Interfaces\MergesStoreRecords;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;
use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreRecord;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKind;
use Siren\StoreRecords\Core\Models\MergeAnswers;
use Siren\StoreRecords\Core\Models\MergeConflict;
use Siren\StoreRecords\Core\Models\MergeResult;
use Siren\StoreRecords\Core\Models\SplitResult;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Merges a kind's records into one, and splits an identity off into a record
 * of its own, for every kind.
 *
 * Both ways a merchant merges, "Merge with…" on one row and the bulk "Merge"
 * on selected rows, call {@see merge()}. It:
 *
 * - refuses a record merged into itself, a record already merged, more than
 *   {@see MAX_RECORDS} records, and anything the kind refuses;
 * - refuses unless the member can reach every Property among the records'
 *   identities, because a merge changes who those stores credit. An identity
 *   for every Property needs org-wide access;
 * - asks the kind's questions, and refuses with
 *   {@see MergeConflictException} until each has an answer it offers;
 * - then, in one unit of work, moves every identity to the survivor, lets the
 *   kind move what else belongs to the records, folds their suggestions into
 *   the survivor's, and sets `mergedIntoId` on the merged records, and on any
 *   record that was merged into them before, so old links resolve in one
 *   step;
 * - announces the kind's own event, then refreshes the survivor's
 *   suggestions.
 *
 * {@see split()} undoes a merge one identity at a time. The identity moves to
 * a new record with what came through it, the two records are marked "not a
 * match" so Siren doesn't suggest undoing the split, and the kind announces
 * it.
 */
class StoreRecordMergeService
{
    /** The most records one merge takes, survivor included. */
    public const MAX_RECORDS = 20;

    /** The signal a split's dismissal is recorded under. */
    public const SPLIT_SIGNAL = 'split_off';

    public function __construct(
        protected UnitOfWork $unitOfWork,
        protected EventStrategy $events,
        protected MergeSuggestionService $suggestions,
        protected ReachableProperties $properties
    ) {
    }

    /**
     * The questions a merge would ask, so a dialog can ask them before the
     * merchant confirms. Runs the same checks as {@see merge()}, and writes
     * nothing.
     *
     * @param list<int> $mergedIds
     * @return list<MergeConflict>
     * @throws MergeRefusedException
     * @throws DatastoreErrorException
     */
    public function preview(StoreRecordKind&MergesStoreRecords $kind, int $survivorId, array $mergedIds): array
    {
        [$survivor, $merged] = $this->loadForMerge($kind, $survivorId, $mergedIds);

        return $kind->mergeConflicts($survivor, $merged);
    }

    /**
     * Merges records into the survivor the merchant picked.
     *
     * @param list<int> $mergedIds The records to merge into the survivor.
     * @param int|null $actorId The user merging, for the activity record.
     * @throws MergeConflictException When a question has no answer, or an answer the question doesn't offer.
     * @throws RecordNotReachableException When the member can't reach every Property among the records' identities.
     * @throws MergeRefusedException When the records can't be merged.
     * @throws RecordNotFoundException When a record doesn't exist.
     * @throws DatastoreErrorException
     */
    public function merge(StoreRecordKind&MergesStoreRecords $kind, int $survivorId, array $mergedIds, MergeAnswers $answers, ?int $actorId = null): MergeResult
    {
        [$survivor, $merged] = $this->loadForMerge($kind, $survivorId, $mergedIds);

        $conflicts = $kind->mergeConflicts($survivor, $merged);
        $unanswered = array_values(array_filter($conflicts, fn (MergeConflict $conflict) => !$answers->has($conflict->key) || !$conflict->accepts($answers->get($conflict->key))));

        if ($unanswered !== []) {
            /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured data returned as JSON, never echoed as HTML. */ throw new MergeConflictException($unanswered);
        }

        $ids = array_map(fn (StoreRecord $record) => $record->getId(), $merged);

        $result = $this->unitOfWork->run(function () use ($kind, $survivor, $merged, $ids, $conflicts, $answers, $actorId): MergeResult {
            $this->moveIdentities($kind, $ids, $survivor->getId());
            $kind->moveForMerge($survivor, $merged, $answers);
            $this->suggestions->foldInto($kind, $survivor->getId(), $ids);

            $records = $kind->getRecords();
            foreach ($ids as $id) {
                $records->update($id, ['mergedIntoId' => $survivor->getId()]);
            }

            // Records merged into these before now point at the survivor.
            foreach (Rows::of($records->andWhere([['column' => 'mergedIntoId', 'operator' => 'IN', 'value' => $ids]]), StoreRecord::class) as $earlier) {
                $records->update($earlier->getId(), ['mergedIntoId' => $survivor->getId()]);
            }

            /** @var StoreRecord $after */
            $after = $records->find($survivor->getId());

            return new MergeResult($kind::getKind(), $after, $survivor, $merged, $conflicts, $answers, $actorId);
        });

        $event = $kind->mergedEvent($result);
        if ($event !== null) {
            $this->events->broadcast($event);
        }

        $this->suggestions->refresh($kind, $survivor->getId());

        return $result;
    }

    /**
     * Splits one identity off its record into a new record of its own.
     *
     * @param int|null $actorId The user splitting, for the activity record.
     * @throws RecordNotReachableException When the member can't reach the identity's Property.
     * @throws MergeRefusedException When the identity is its record's only one.
     * @throws RecordNotFoundException When the identity or its record doesn't exist.
     * @throws DatastoreErrorException
     */
    public function split(StoreRecordKind&MergesStoreRecords $kind, int $identityId, ?int $actorId = null): SplitResult
    {
        $identities = $kind->getIdentities();
        /** @var StoreIdentity $identity */
        $identity = $identities->find($identityId);
        $from = $this->find($kind, $identity->getRecordId());

        $this->assertReachable([$identity->getPropertyId()]);

        $siblings = $identities->countAndWhere([
            ['column' => $kind->getRecordIdColumn(), 'operator' => '=', 'value' => $from->getId()],
        ]);

        if ($siblings < 2) {
            throw new MergeRefusedException('This is the only store copy of the record, so there is nothing to split off.');
        }

        $result = $this->unitOfWork->run(function () use ($kind, $identity, $from, $actorId): SplitResult {
            $records = $kind->getRecords();
            /** @var StoreRecord $into */
            $into = $records->create($kind->splitRecordValues($identity, $from));

            $kind->getIdentities()->update($identity->getId(), [$kind->getRecordIdColumn() => $into->getId()]);
            /** @var StoreIdentity $moved */
            $moved = $kind->getIdentities()->find($identity->getId());

            $kind->moveForSplit($moved, $from, $into);
            $this->suggestions->dismissPair($kind, $from->getId(), $into->getId(), self::SPLIT_SIGNAL);

            return new SplitResult($kind::getKind(), $moved, $from, $into, $actorId);
        });

        $event = $kind->splitEvent($result);
        if ($event !== null) {
            $this->events->broadcast($event);
        }

        $this->suggestions->refresh($kind, $result->into->getId());

        return $result;
    }

    /**
     * @param list<int> $mergedIds
     * @return array{0: StoreRecord, 1: list<StoreRecord>}
     * @throws MergeRefusedException
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    protected function loadForMerge(StoreRecordKind&MergesStoreRecords $kind, int $survivorId, array $mergedIds): array
    {
        $mergedIds = array_values(array_unique(array_map('intval', $mergedIds)));

        if ($mergedIds === []) {
            throw new MergeRefusedException('Pick at least one other record to merge.');
        }

        if (in_array($survivorId, $mergedIds, true)) {
            throw new MergeRefusedException('A record can\'t be merged into itself.');
        }

        if (count($mergedIds) + 1 > static::MAX_RECORDS) {
            throw new MergeRefusedException(\esc_html(sprintf('Merge at most %d records at a time.', static::MAX_RECORDS)));
        }

        $survivor = $this->find($kind, $survivorId);
        $merged = array_map(fn (int $id) => $this->find($kind, $id), $mergedIds);

        foreach ([$survivor, ...$merged] as $record) {
            if ($record->getMergedIntoId() !== null) {
                throw new MergeRefusedException(\esc_html(sprintf('Record %d was already merged into another one.', $record->getId())));
            }
        }

        $kind->assertMergeable($survivor, $merged);
        $this->assertReachable($this->propertiesOf($kind, [$survivorId, ...$mergedIds]));

        return [$survivor, $merged];
    }

    /**
     * Refuses unless the member can reach every Property among the records'
     * identities, as a merge of them needs. Dismissing a suggestion to merge
     * them asks the same.
     *
     * @param list<int> $recordIds
     * @throws RecordNotReachableException
     * @throws DatastoreErrorException
     */
    public function assertReaches(StoreRecordKind $kind, array $recordIds): void
    {
        $this->assertReachable($this->propertiesOf($kind, $recordIds));
    }

    /**
     * Every Property among the records' identities.
     *
     * @param list<int> $recordIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function propertiesOf(StoreRecordKind $kind, array $recordIds): array
    {
        $properties = [];

        foreach (Rows::of($kind->getIdentities()->andWhere([['column' => $kind->getRecordIdColumn(), 'operator' => 'IN', 'value' => $recordIds]]), StoreIdentity::class) as $identity) {
            $properties[$identity->getPropertyId()] = true;
        }

        return array_keys($properties);
    }

    /**
     * Refuses unless the member can reach each Property. Property 0 is a
     * standalone install's own store, or every Property, which needs
     * org-wide access. Where Siren has no Properties, everything is reachable.
     *
     * @param list<int> $propertyIds
     * @throws RecordNotReachableException
     */
    protected function assertReachable(array $propertyIds): void
    {
        $reachable = $this->properties->getReachablePropertyIds();

        if ($reachable === null) {
            return;
        }

        foreach ($propertyIds as $propertyId) {
            if ($propertyId === Fields::EVERY_PROPERTY || !in_array($propertyId, $reachable, true)) {
                throw new RecordNotReachableException('You can\'t change records that belong to stores you can\'t reach.');
            }
        }
    }

    /**
     * @param list<int> $recordIds
     * @throws DatastoreErrorException
     */
    protected function moveIdentities(StoreRecordKind $kind, array $recordIds, int $survivorId): void
    {
        $identities = $kind->getIdentities();

        foreach (Rows::of($identities->andWhere([['column' => $kind->getRecordIdColumn(), 'operator' => 'IN', 'value' => $recordIds]]), StoreIdentity::class) as $identity) {
            $identities->update($identity->getId(), [$kind->getRecordIdColumn() => $survivorId]);
        }
    }

    /**
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    protected function find(StoreRecordKind $kind, int $recordId): StoreRecord
    {
        $record = $kind->getRecords()->find($recordId);

        if (!$record instanceof StoreRecord) {
            throw new RecordNotFoundException(\esc_html(sprintf('No %s record %d.', $kind::getKind(), $recordId)));
        }

        return $record;
    }
}
