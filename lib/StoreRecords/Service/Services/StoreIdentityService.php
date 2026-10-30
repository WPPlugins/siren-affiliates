<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\StoreRecords\Core\Support\Rows;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\StoreRecords\Core\Events\StoreIdentityRecorded;
use Siren\StoreRecords\Core\Interfaces\MergesStoreRecords;
use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreRecord;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKind;
use Siren\StoreRecords\Core\Models\IdentityOutcome;
use Siren\StoreRecords\Core\Models\StoreFact;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Turns what a store reported into an identity, for every kind: the create,
 * join or adopt step the shared section of the coupon design sets out.
 *
 * For one fact it looks, in order, for:
 *
 * 1. **The store's own copy,** by the platform key, and updates it.
 * 2. **A live identity at the same store with the same match value.** For a
 *    fact that names the store's id, only one Siren learned without an id,
 *    from a sale or by hand, which it adopts. For a fact with no id, such as
 *    a sale naming a code, any live one, which it returns as it is.
 * 3. **A deleted identity at the same store with the same value.** The store
 *    recreated the same thing, so the new identity joins that record.
 * 4. **A wide identity that covers the store,** one carried over from older
 *    data for every Property or every integration. The new identity joins
 *    its record, most specific first: this Property and every integration,
 *    then every Property and this integration, then every store.
 * 5. **Otherwise** a new record, with the identity as its first.
 *
 * It also keeps the rules every kind shares:
 *
 * - An event older than the identity's last change changes nothing, so a
 *   late update can't undo a delete.
 * - A rename changes the record's own name or code only while the record
 *   has this one identity, so one store can't rename a record several
 *   stores share.
 * - A fact that says the store deleted a copy Siren never saw writes nothing.
 * - Two requests that record the same store copy at once collide on the
 *   platform key or the live-value rule. The loser's write is undone and it
 *   tries once more, when it finds the winner's identity.
 *
 * Each fact is written in one unit of work, and
 * {@see StoreIdentityRecorded} is raised once it is saved.
 */
class StoreIdentityService
{
    /** How many times one fact is tried when another request records the same copy at once. */
    protected const ATTEMPTS = 2;

    /** How many merges a record link is followed through. */
    protected const MERGE_HOPS = 10;

    public function __construct(
        protected UnitOfWork $unitOfWork,
        protected EventStrategy $events,
        protected DateFormatterService $dates
    ) {
    }

    /**
     * Records one store fact.
     *
     * @throws DuplicateEntryException When another live identity at the store still holds a value the fact claims.
     * @throws DatastoreErrorException
     */
    public function record(StoreRecordKind $kind, StoreFact $fact): IdentityOutcome
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                $outcome = $this->unitOfWork->run(fn () => $this->place($kind, $fact));
                break;
            } catch (DuplicateEntryException $e) {
                if ($attempt >= static::ATTEMPTS) {
                    throw $e;
                }
            }
        }

        if ($outcome->wroteSomething()) {
            $this->events->broadcast(new StoreIdentityRecorded($outcome));
        }

        return $outcome;
    }

    /**
     * Finds the identity a fact names without writing anything: the store's
     * copy by platform key, or a live identity at the store with the same
     * match value. A sale's code is matched to its identity this way.
     *
     * @throws DatastoreErrorException
     */
    public function find(StoreRecordKind $kind, StoreFact $fact): ?StoreIdentity
    {
        if ($fact->getPlatformId() !== null) {
            $own = $this->byPlatformKey($kind, $fact);

            if ($own !== null) {
                return $own;
            }
        }

        $match = $kind->matchClauses($fact);

        return $match === [] ? null : ($this->atStore($kind, $fact, $match, false, $kind->matchesOnlyWithoutPlatformId($fact))[0] ?? null);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function place(StoreRecordKind $kind, StoreFact $fact): IdentityOutcome
    {
        $platformId = $fact->getPlatformId();

        if ($platformId !== null) {
            $own = $this->byPlatformKey($kind, $fact);

            if ($own !== null) {
                return $this->apply($kind, $fact, $own);
            }
        }

        $match = $kind->matchClauses($fact);
        $joinRecordId = null;

        if ($match !== []) {
            $live = $this->atStore($kind, $fact, $match, false, $platformId !== null || $kind->matchesOnlyWithoutPlatformId($fact))[0] ?? null;

            if ($live !== null) {
                return $this->apply($kind, $fact, $live);
            }

            $joinRecordId = $this->recreatedRecord($kind, $fact, $match) ?? $this->wideRecord($kind, $fact, $match);
        }

        if ($fact->getDeleted() === true) {
            // The store deleted a copy Siren never saw. There is nothing to keep.
            return new IdentityOutcome($kind::getKind(), IdentityOutcome::UNCHANGED, null, null, $fact);
        }

        if ($joinRecordId === null) {
            $record = $kind->getRecords()->create($kind->recordValues($fact, true));
            $recordId = (int) $record->getIdentity()['id'];
        } else {
            $recordId = $joinRecordId;
        }

        /** @var StoreIdentity $identity */
        $identity = $kind->getIdentities()->create([
            ...$kind->identityValues($fact),
            $kind->getRecordIdColumn() => $recordId,
            Fields::PROPERTY_ID => $fact->getPropertyId(),
            Fields::INTEGRATION => $fact->getIntegration(),
            Fields::PLATFORM_ID => $platformId,
            Fields::DELETED => 0,
            Fields::DATE_MODIFIED => $this->dates->getDateStringOrNull($fact->getChangedAt()),
        ]);

        return new IdentityOutcome(
            $kind::getKind(),
            $joinRecordId === null ? IdentityOutcome::CREATED : IdentityOutcome::JOINED,
            $identity,
            null,
            $fact
        );
    }

    /**
     * Applies a fact to the identity it names.
     *
     * @throws DatastoreErrorException
     */
    protected function apply(StoreRecordKind $kind, StoreFact $fact, StoreIdentity $identity): IdentityOutcome
    {
        $knownToStore = $identity->getPlatformId() !== null;

        if ($knownToStore && $fact->getChangedAt() < $identity->getModifiedDate()) {
            return new IdentityOutcome($kind::getKind(), IdentityOutcome::UNCHANGED, $identity, $identity, $fact);
        }

        $current = $identity->getMatchValues();
        $matchColumns = $kind->getMatchColumns();
        $changes = [];
        $renamed = false;

        foreach ($kind->identityValues($fact) as $column => $value) {
            if (!in_array($column, $matchColumns, true)) {
                // A column Siren doesn't match by, such as a last-seen time.
                // It's written with any other change, and is no change itself.
                $changes[$column] = $value;
                continue;
            }

            // A fact without the store's id, such as a sale naming a code,
            // only names the identity. It never respells the store's copy.
            if ($fact->getPlatformId() !== null && (string) ($current[$column] ?? '') !== (string) $value) {
                $changes[$column] = $value;
                $renamed = true;
            }
        }

        $significant = $renamed;
        $adopted = !$knownToStore && $fact->getPlatformId() !== null;

        if ($adopted) {
            $changes[Fields::PLATFORM_ID] = $fact->getPlatformId();
            $significant = true;
        }

        if ($fact->getDeleted() !== null && $fact->getDeleted() !== $identity->isDeleted()) {
            $changes[Fields::DELETED] = $fact->getDeleted() ? 1 : 0;
            $significant = true;
        }

        if ($fact->getPlatformId() !== null && $fact->getChangedAt() > $identity->getModifiedDate()) {
            $changes[Fields::DATE_MODIFIED] = $this->dates->getDateStringOrNull($fact->getChangedAt());
        }

        if ($changes === []) {
            return new IdentityOutcome($kind::getKind(), IdentityOutcome::UNCHANGED, $identity, $identity, $fact);
        }

        if ($renamed && $knownToStore) {
            $this->absorbPending($kind, $fact, $identity);
        }

        $identities = $kind->getIdentities();
        $identities->update($identity->getId(), $changes);
        /** @var StoreIdentity $after */
        $after = $identities->find($identity->getId());

        if ($renamed) {
            $this->followRename($kind, $fact, $after);
        }

        $result = $adopted ? IdentityOutcome::ADOPTED : ($significant ? IdentityOutcome::UPDATED : IdentityOutcome::UNCHANGED);

        return new IdentityOutcome($kind::getKind(), $result, $after, $identity, $fact);
    }

    /**
     * Folds into a store's own identity any identity at the same store that
     * Siren learned without the store's id and that holds the value the
     * store now gives this one.
     *
     * A sale, a merchant's link or a code typed in by hand can name a code
     * before the store reports the coupon that has it, such as when a coupon
     * is renamed and a link for the new code arrives first. That identity is
     * the store's own coupon, so it stops being separate: what came through
     * it moves to this identity's record (the kind's
     * {@see \Siren\StoreRecords\Core\Interfaces\MergesStoreRecords::absorbPending()}),
     * the pending identity goes, and its record, when nothing else is left
     * on it, points at this one, so old links resolve.
     *
     * @throws DatastoreErrorException
     */
    protected function absorbPending(StoreRecordKind $kind, StoreFact $fact, StoreIdentity $identity): void
    {
        $match = $kind->matchClauses($fact);

        if ($match === []) {
            return;
        }

        $into = $this->liveRecord($kind, $identity->getRecordId());

        foreach ($this->atStore($kind, $fact, $match, false, true) as $pending) {
            if ($pending->getId() === $identity->getId()) {
                continue;
            }

            $from = $this->liveRecord($kind, $pending->getRecordId());

            if ($into !== null && $from !== null && $from->getId() !== $into->getId() && $kind instanceof MergesStoreRecords) {
                $kind->absorbPending($into, $from, $pending, $identity);
            }

            $kind->getIdentities()->delete($pending->getId());

            if ($from !== null && $into !== null && $from->getId() !== $into->getId()) {
                $left = $kind->getIdentities()->countAndWhere([
                    ['column' => $kind->getRecordIdColumn(), 'operator' => '=', 'value' => $from->getId()],
                ]);

                if ($left === 0) {
                    $kind->getRecords()->update($from->getId(), ['mergedIntoId' => $into->getId()]);
                }
            }
        }
    }

    /**
     * Gives the record the store's new name or code while the record has
     * only this identity.
     *
     * @throws DatastoreErrorException
     */
    protected function followRename(StoreRecordKind $kind, StoreFact $fact, StoreIdentity $identity): void
    {
        $values = $kind->recordValues($fact, false);

        if ($values === []) {
            return;
        }

        $siblings = $kind->getIdentities()->countAndWhere([
            ['column' => $kind->getRecordIdColumn(), 'operator' => '=', 'value' => $identity->getRecordId()],
        ]);

        if ($siblings === 1) {
            $kind->getRecords()->update($identity->getRecordId(), $values);
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function byPlatformKey(StoreRecordKind $kind, StoreFact $fact): ?StoreIdentity
    {
        $found = Rows::of($kind->getIdentities()->andWhere([
            ['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => $fact->getPropertyId()],
            ['column' => Fields::INTEGRATION, 'operator' => '=', 'value' => $fact->getIntegration()],
            ['column' => Fields::PLATFORM_ID, 'operator' => '=', 'value' => $fact->getPlatformId()],
        ], 1), StoreIdentity::class);

        return $found[0] ?? null;
    }

    /**
     * Identities at the fact's own store that hold one of its match values,
     * oldest first.
     *
     * @param list<array{column: string, operator: string, value: mixed}> $match
     * @return list<StoreIdentity>
     * @throws DatastoreErrorException
     */
    protected function atStore(StoreRecordKind $kind, StoreFact $fact, array $match, bool $deleted, bool $withoutPlatformId): array
    {
        $store = [
            ['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => $fact->getPropertyId()],
            ['column' => Fields::INTEGRATION, 'operator' => '=', 'value' => $fact->getIntegration()],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => $deleted ? 1 : 0],
        ];

        if ($withoutPlatformId) {
            $store[] = ['column' => Fields::PLATFORM_ID, 'operator' => 'IS NULL', 'value' => null];
        }

        return $this->identitiesWhere($kind, [
            ['type' => 'AND', 'clauses' => $store],
            ['type' => 'OR', 'clauses' => $match],
        ]);
    }

    /**
     * The record of a deleted identity at the same store with the same
     * value, when the store recreated it and the record takes the join.
     *
     * @param list<array{column: string, operator: string, value: mixed}> $match
     * @throws DatastoreErrorException
     */
    protected function recreatedRecord(StoreRecordKind $kind, StoreFact $fact, array $match): ?int
    {
        foreach (array_reverse($this->atStore($kind, $fact, $match, true, false)) as $identity) {
            $record = $this->liveRecord($kind, $identity->getRecordId());

            if ($record !== null && $kind->acceptsJoin($record)) {
                return $record->getId();
            }
        }

        return null;
    }

    /**
     * The record of the most specific live wide identity that covers the
     * fact's store and holds the same value, when it takes the join.
     *
     * @param list<array{column: string, operator: string, value: mixed}> $match
     * @throws DatastoreErrorException
     */
    protected function wideRecord(StoreRecordKind $kind, StoreFact $fact, array $match): ?int
    {
        $propertyId = $fact->getPropertyId();
        $integration = $fact->getIntegration();

        $covering = $this->identitiesWhere($kind, [
            ['type' => 'AND', 'clauses' => [
                ['column' => Fields::PROPERTY_ID, 'operator' => 'IN', 'value' => array_values(array_unique([$propertyId, Fields::EVERY_PROPERTY]))],
                ['column' => Fields::INTEGRATION, 'operator' => 'IN', 'value' => array_values(array_unique([$integration, Fields::EVERY_INTEGRATION]))],
                ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
            ]],
            ['type' => 'OR', 'clauses' => $match],
        ]);

        $covering = array_values(array_filter(
            $covering,
            fn (StoreIdentity $wide) => !($wide->getPropertyId() === $propertyId && $wide->getIntegration() === $integration)
        ));

        usort($covering, fn (StoreIdentity $a, StoreIdentity $b) => [self::specificity($b, $fact), $a->getId()] <=> [self::specificity($a, $fact), $b->getId()]);

        foreach ($covering as $wide) {
            $record = $this->liveRecord($kind, $wide->getRecordId());

            if ($record !== null && $kind->acceptsJoin($record)) {
                return $record->getId();
            }
        }

        return null;
    }

    /**
     * How closely a wide identity covers the fact's store: its Property
     * counts more than its integration, so "this Property, every
     * integration" ranks above "every Property, this integration".
     */
    protected static function specificity(StoreIdentity $wide, StoreFact $fact): int
    {
        return ($wide->getPropertyId() === $fact->getPropertyId() ? 2 : 0)
            + ($wide->getIntegration() === $fact->getIntegration() ? 1 : 0);
    }

    /**
     * The record, followed through any merges to the one that survived.
     *
     * @throws DatastoreErrorException
     */
    protected function liveRecord(StoreRecordKind $kind, int $recordId): ?StoreRecord
    {
        for ($hop = 0; $hop < static::MERGE_HOPS; $hop++) {
            try {
                $record = $kind->getRecords()->find($recordId);
            } catch (RecordNotFoundException $e) {
                return null;
            }

            if (!$record instanceof StoreRecord) {
                return null;
            }

            $into = $record->getMergedIntoId();

            if ($into === null) {
                return $record;
            }

            $recordId = $into;
        }

        return null;
    }

    /**
     * @param list<array{type: string, clauses: list<array{column: string, operator: string, value: mixed}>}> $conditions
     * @return list<StoreIdentity>
     * @throws DatastoreErrorException
     */
    protected function identitiesWhere(StoreRecordKind $kind, array $conditions): array
    {
        return Rows::of($kind->getIdentities()->where($conditions, 50, null, Fields::ID, 'ASC'), StoreIdentity::class);
    }
}
