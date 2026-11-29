<?php

namespace Siren\Collaborators\Database\Service\Datastores\MembershipHold;

use DateTimeImmutable;
use DateTimeInterface;
use Siren\Vendor\PHPNomad\Database\Exceptions\QueryBuilderException;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\MembershipHold\Interfaces\MembershipHoldDatastoreHandler;
use Siren\Collaborators\Core\Enums\MembershipSource;
use Siren\Collaborators\Core\Models\Adapters\MembershipHoldAdapter;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipHold;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Core\Interfaces\RecordsAwaitingCutover;
use Siren\Core\Interfaces\SetIfEqualsStrategy;
use Siren\Core\Interfaces\SetWhereNullInStrategy;
use Siren\Reporting\Database\Service\Queries\RawSelect;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Membership holds in their own table, scoped to the organization on Siren
 * Cloud as every membership row is.
 *
 * It writes and reads as {@see MembershipHoldDatastoreHandler} lists. open
 * goes through InsertIgnoringDuplicatesStrategy and endOpen through
 * {@see SetWhereNullInStrategy}, with the organization in their conditions
 * on Siren Cloud, so a list of collaborators costs one statement per 500
 * and two removals never both end one hold. openHolds and forCollaborator
 * select the rows straight from the table, scoped to the organization, and
 * build each model through the adapter, so neither reads the framework's
 * model cache. deleteForCollaborator and deleteForPlace each send one
 * DELETE through DeleteWhereInStrategy, with the organization in its
 * conditions on Siren Cloud.
 */
class MembershipHoldDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements MembershipHoldDatastoreHandler, \Siren\Collaborators\Core\Interfaces\MembershipHistoryDeletion, \Siren\Collaborators\Core\Interfaces\MembershipHistoryMove
{
    /** The migration entity a hold is, as a store's move copies it. */
    protected const MIGRATION_ENTITY = 'membership_hold';

    /** How long an ending in flight stays leased to the call that claimed it. */
    private const LEASE_SECONDS = 3600;

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        MembershipHoldsTable $table,
        MembershipHoldAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping,
        protected SetWhereNullInStrategy $setWhereNullIn,
        protected \Siren\Core\Interfaces\InsertIgnoringDuplicatesStrategy $insertIgnoringDuplicates,
        protected \Siren\Core\Interfaces\DeleteWhereInStrategy $deleteWhereIn,
        protected SetIfEqualsStrategy $setIfEquals,
        protected ?RecordsAwaitingCutover $cutover = null
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = MembershipHold::class;
        /** @phpstan-ignore assign.propertyType (MembershipHoldsTable implements Interfaces\Table; framework property-covariance false-positive, the same one CreditHoldsTable carries) */
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /** @inheritDoc */
    public function open(MembershipPlace $place, array $collaboratorIds, MembershipCause $cause, ?DateTimeInterface $startedAt, ?DateTimeInterface $endsAt = null): int
    {
        $rows = [];
        foreach (self::distinct($collaboratorIds) as $collaboratorId) {
            $rows[] = $this->datedAttributes($this->tenantScoping->decorateAttributes([
                'collaboratorId' => $collaboratorId,
                'placeType' => $place->type,
                'placeId' => $place->id,
                'source' => $cause->source->value,
                'sourceId' => $cause->sourceId,
                'depth' => $cause->depth,
                'startedAt' => self::dateString($startedAt),
                'endsAt' => self::dateString($endsAt),
                'openKey' => $cause->key(),
            ], $this->table));
        }

        if ($rows === []) {
            return 0;
        }

        return $this->insertIgnoringDuplicates->insertIgnoringDuplicates($this->table->getName(), $rows);
    }

    /** @inheritDoc */
    public function openHolds(MembershipPlace $place, array $collaboratorIds, bool $withEndingsInFlight = false): array
    {
        $collaboratorIds = self::distinct($collaboratorIds);

        if ($collaboratorIds === []) {
            return [];
        }

        return $this->readHolds([
            ['column' => 'placeType', 'operator' => '=', 'value' => $place->type],
            ['column' => 'placeId', 'operator' => '=', 'value' => $place->id],
            ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => $collaboratorIds],
            // An ending in flight is ended and not yet finished.
            ['column' => $withEndingsInFlight ? 'finishedAt' : 'endedAt', 'operator' => 'IS NULL', 'value' => []],
        ]);
    }

    /** @inheritDoc */
    public function endOpen(
        MembershipPlace $place,
        array $collaboratorIds,
        MembershipCause $endCause,
        DateTimeInterface $at,
        ?MembershipCause $ofCause = null,
        ?array $rowData = null
    ): int {
        $collaboratorIds = self::distinct($collaboratorIds);

        if ($collaboratorIds === []) {
            return 0;
        }

        $where = ['placeType' => $place->type, 'placeId' => $place->id];
        if ($ofCause !== null) {
            $where['openKey'] = $ofCause->key();
        }

        $endedAt = self::dateString($at);
        $set = [
            'endedAt' => $endedAt,
            'finishedAt' => $endedAt,
            'endSource' => $endCause->source->value,
            'endSourceId' => $endCause->sourceId,
            'endDepth' => $endCause->depth,
            'openKey' => null,
        ];
        if ($rowData !== null) {
            $set['rowData'] = $this->encodeRowData($rowData);
        }

        return $this->setWhereNullIn->setWhereNullIn(
            $this->table->getName(),
            $this->tenantScoping->decorateCompoundKey($where, $this->table),
            'collaboratorId',
            $collaboratorIds,
            'endedAt',
            $set
        );
    }

    /** @inheritDoc */
    public function forCollaborator(int $collaboratorId): array
    {
        return $this->readHolds([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
        ]);
    }

    /**
     * @inheritDoc
     *
     * One select of those collaborators' holds, scoped to the organization,
     * through readHolds().
     */
    public function forCollaborators(array $collaboratorIds): array
    {
        $collaboratorIds = self::distinct($collaboratorIds);

        if ($collaboratorIds === []) {
            return [];
        }

        return $this->readHolds([
            ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => $collaboratorIds],
        ]);
    }

    /**
     * @inheritDoc
     *
     * One select of the collaborator's holds whose endedAt is null, scoped to
     * the organization, through readHolds().
     */
    public function openForCollaborator(int $collaboratorId): array
    {
        return $this->readHolds([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'endedAt', 'operator' => 'IS NULL', 'value' => []],
        ]);
    }

    /**
     * @inheritDoc
     *
     * One select reads both records' holds in the organization. The merged
     * record's open holds whose cause the survivor holds open at the same
     * place are ended through SetWhereNullInStrategy, which also clears their
     * open key so the move cannot clash with the survivor's. One update
     * through the query strategy then gives every hold of the merged record,
     * scoped to the organization, to the survivor. The count is the merged
     * record's holds the read found, since that update reports none.
     */
    public function moveToCollaborator(int $fromId, int $intoId, MembershipCause $clashCause, DateTimeInterface $at): int
    {
        if ($fromId === $intoId) {
            return 0;
        }

        $holds = $this->readHolds([
            ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => [$fromId, $intoId]],
        ]);
        $fromHolds = array_values(array_filter($holds, fn(MembershipHold $hold): bool => $hold->getCollaboratorId() === $fromId));

        if ($fromHolds === []) {
            return 0;
        }

        $clashIds = $this->clashingHoldIds(
            $fromHolds,
            array_filter($holds, fn(MembershipHold $hold): bool => $hold->getCollaboratorId() === $intoId)
        );

        if ($clashIds !== []) {
            $endedAt = self::dateString($at);
            $this->setWhereNullIn->setWhereNullIn(
                $this->table->getName(),
                $this->tenantScoping->decorateCompoundKey(['collaboratorId' => $fromId], $this->table),
                'id',
                $clashIds,
                'endedAt',
                [
                    'endedAt' => $endedAt,
                    'finishedAt' => $endedAt,
                    'endSource' => $clashCause->source->value,
                    'endSourceId' => $clashCause->sourceId,
                    'endDepth' => $clashCause->depth,
                    'openKey' => null,
                ]
            );
        }

        $this->serviceProvider->queryStrategy->update(
            $this->table,
            $this->tenantScoping->decorateCompoundKey(['collaboratorId' => $fromId], $this->table),
            ['collaboratorId' => $intoId]
        );

        return count($fromHolds);
    }

    /** @inheritDoc */
    public function due(DateTimeInterface $now, int $limit): array
    {
        $limit = max(1, $limit);
        $at = self::dateString($now);
        // A hold given up on is never due, and a failed one waits for its
        // next attempt. Both parts leave them out.
        $retryable = [
            ['type' => 'AND', 'clauses' => [['column' => 'deadAt', 'operator' => 'IS NULL', 'value' => []]]],
            ['type' => 'OR', 'clauses' => [
                ['column' => 'nextAttemptAt', 'operator' => 'IS NULL', 'value' => []],
                ['column' => 'nextAttemptAt', 'operator' => '<=', 'value' => $at],
            ]],
        ];

        // Each part reads one index range of MembershipHoldsTable: open holds
        // past their end, then endings the run left unfinished.
        $openPastEnd = $this->dueSelect('open_end_index', [
            ['type' => 'AND', 'clauses' => [
                ['column' => 'endedAt', 'operator' => 'IS NULL', 'value' => []],
                ['column' => 'endsAt', 'operator' => '<=', 'value' => $at],
            ]],
            ...$retryable,
        ], $limit);
        $inFlight = $this->dueSelect('unfinished_index', [
            ['type' => 'AND', 'clauses' => [
                ['column' => 'finishedAt', 'operator' => 'IS NULL', 'value' => []],
                ['column' => 'endedAt', 'operator' => 'IS NOT NULL', 'value' => []],
            ]],
            ...$retryable,
        ], $limit);

        try {
            /** @phpstan-ignore phpnomad.database.scope (each part is scoped by dueSelect, and the union adds no condition) */
            $rows = $this->serviceProvider->queryStrategy->query(new RawSelect(
                "({$openPastEnd}) UNION ALL ({$inFlight}) ORDER BY id ASC LIMIT {$limit}"
            ));
        } catch (RecordNotFoundException $e) {
            // No hold is due.
            return [];
        }

        $holds = [];
        foreach ($rows as $row) {
            /** @var MembershipHold $hold */
            $hold = $this->modelAdapter->toModel((array) $row);
            $holds[] = $hold;
        }

        return $holds;
    }

    /** @inheritDoc */
    public function endOne(int $holdId, MembershipCause $endCause, DateTimeInterface $at, bool $finished, ?array $rowData = null): int
    {
        $endedAt = self::dateString($at);
        $set = [
            'endedAt' => $endedAt,
            'endSource' => $endCause->source->value,
            'endSourceId' => $endCause->sourceId,
            'endDepth' => $endCause->depth,
            'openKey' => null,
        ];
        if ($finished) {
            $set['finishedAt'] = $endedAt;
        } else {
            // The lease: due() leaves the ending to this caller for an hour.
            $set['nextAttemptAt'] = self::dateString(DateTimeImmutable::createFromInterface($at)->modify('+' . self::LEASE_SECONDS . ' seconds'));
        }
        if ($rowData !== null) {
            $set['rowData'] = $this->encodeRowData($rowData);
        }

        return $this->setOnOne($holdId, 'endedAt', $set);
    }

    /**
     * @inheritDoc
     *
     * A compare-and-swap on nextAttemptAt, with the strategies both
     * platforms bind. The hold is read, scoped, and refused in PHP when it
     * is not ended, is finished or dead, or is leased past $at. Then
     * nextAttemptAt moves to $at plus the lease only while it still holds
     * the value read: through SetWhereNullInStrategy when it was null, and
     * SetIfEqualsStrategy otherwise. Two callers that read the same value
     * cannot both swap it. A hold finished or marked dead between the read
     * and the swap cannot slip through either, because whoever did that
     * held the lease first, and taking it changed the value the swap
     * compares. The read is one statement more than a single guarded
     * update, on retried endings only.
     */
    public function lease(int $holdId, DateTimeInterface $at): int
    {
        $read = $this->readHolds([['column' => 'id', 'operator' => '=', 'value' => $holdId]]);
        $hold = $read[0] ?? null;

        if ($hold === null || $hold->isOpen() || $hold->getFinishedAt() !== null || $hold->getDeadAt() !== null) {
            return 0;
        }

        $leasedUntil = $hold->getNextAttemptAt();
        if ($leasedUntil !== null && $leasedUntil > $at) {
            return 0;
        }

        $until = DateTimeImmutable::createFromInterface($at)->modify('+' . self::LEASE_SECONDS . ' seconds')->format('Y-m-d H:i:s');

        if ($leasedUntil === null) {
            return $this->setOnOne($holdId, 'nextAttemptAt', ['nextAttemptAt' => $until]);
        }

        return $this->setIfEquals->setIfEquals(
            $this->table->getName(),
            $this->tenantScoping->decorateCompoundKey(['id' => $holdId], $this->table),
            'nextAttemptAt',
            $leasedUntil->format('Y-m-d H:i:s'),
            $until
        ) ? 1 : 0;
    }

    /** @inheritDoc */
    public function finish(int $holdId, DateTimeInterface $at): int
    {
        return $this->setOnOne($holdId, 'finishedAt', ['finishedAt' => self::dateString($at)]);
    }

    /** @inheritDoc */
    public function retryLater(int $holdId, int $attempts, string $error, DateTimeInterface $nextAttemptAt): int
    {
        return $this->setOnUnfinished($holdId, [
            'attempts' => $attempts,
            'lastError' => self::errorText($error),
            'nextAttemptAt' => self::dateString($nextAttemptAt),
        ]);
    }

    /** @inheritDoc */
    public function giveUp(int $holdId, int $attempts, string $error, DateTimeInterface $at): int
    {
        return $this->setOnUnfinished($holdId, [
            'attempts' => $attempts,
            'lastError' => self::errorText($error),
            'nextAttemptAt' => null,
            'deadAt' => self::dateString($at),
        ]);
    }

    /** @inheritDoc */
    public function deleteForCollaborator(int $collaboratorId): void
    {
        $this->deleteWhereIn->deleteWhereIn(
            $this->table->getName(),
            $this->tenantScoping->decorateCompoundKey([], $this->table),
            'collaboratorId',
            [$collaboratorId]
        );
    }

    /** @inheritDoc */
    public function deleteForPlace(MembershipPlace $place): void
    {
        $this->deleteWhereIn->deleteWhereIn(
            $this->table->getName(),
            $this->tenantScoping->decorateCompoundKey(['placeType' => $place->type], $this->table),
            'placeId',
            [$place->id]
        );
    }

    /**
     * One part of the due read: every column of the holds the conditions
     * match in the caller's organization, by id, at most $limit of them, as
     * SQL that reads them through $index. The clause builder escapes each
     * value.
     *
     * The index is named because MySQL, with statistics not yet brought up
     * to date after many holds are written, picks the organization index and
     * walks every hold of the org. Named, the read stays on the range of
     * holds that can be due, whatever the statistics say.
     *
     * @param string $index An index of MembershipHoldsTable, by name.
     * @param array<int, array<string, mixed>> $groups
     * @throws DatastoreErrorException When the query cannot be built.
     */
    protected function dueSelect(string $index, array $groups, int $limit): string
    {
        try {
            $this->initiateQuery($limit, null, 'id', 'ASC', ['*'])
                ->buildConditions($this->scopedConditions($groups));
            $sql = $this->serviceProvider->queryBuilder->build();
        } catch (QueryBuilderException $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a datastore failure for the log or a JSON error response; never echoed as HTML.
            throw new DatastoreErrorException(\esc_html('The due holds could not be read: ' . $e->getMessage()));
        }

        $sql = $this->withoutHoldsAwaitingCutover($sql);
        $from = "FROM {$this->table->getName()} AS {$this->table->getAlias()} ";
        $at = strpos($sql, $from);

        // The builder writes the table this way on every platform. Should it
        // ever not, the read still answers the same holds, only through
        // whichever index MySQL picks.
        return $at === false ? $sql : substr_replace($sql, $from . "FORCE INDEX ({$index}) ", $at, strlen($from));
    }

    /**
     * Leaves out of a due read, in its own statement, the holds a store's
     * move copied while that store has not cut over, so the run's cap
     * counts only holds it may act on (S16-F8,
     * docs/architecture/enrollers-migration.md). The condition joins the
     * statement's WHERE before its ORDER BY. Where no hold can wait, as on
     * WordPress, the statement stays as built.
     *
     * @throws DatastoreErrorException When the statement has no place for the condition.
     */
    protected function withoutHoldsAwaitingCutover(string $sql): string
    {
        $condition = $this->cutover?->notAwaitingCondition(self::MIGRATION_ENTITY, $this->table->getAlias());

        if ($condition === null) {
            return $sql;
        }

        $order = strrpos($sql, ' ORDER BY ');

        if ($order === false || stripos($sql, ' WHERE ') === false) {
            throw new DatastoreErrorException('The due holds could not be read: the statement has no place for the cutover condition.');
        }

        return substr_replace($sql, " AND {$condition}", $order, 0);
    }

    /**
     * Sets columns on one hold of the caller's organization in one UPDATE,
     * guarded by $nullColumn still being NULL, which $set fills.
     *
     * @param array<string, int|string|null> $set
     * @return int 1 when it changed the hold, 0 otherwise.
     * @throws DatastoreErrorException
     */
    protected function setOnOne(int $holdId, string $nullColumn, array $set): int
    {
        return $this->setWhereNullIn->setWhereNullIn(
            $this->table->getName(),
            $this->tenantScoping->decorateCompoundKey([], $this->table),
            'id',
            [$holdId],
            $nullColumn,
            $set
        );
    }

    /**
     * Sets columns on one unfinished hold of the caller's organization.
     *
     * The guarded strategy needs the guard column among the columns it sets,
     * and these writes leave finishedAt as it is. So the hold is read first,
     * scoped and unfinished, and then written by id within the organization.
     * A run that finishes the hold between the two leaves these columns on a
     * finished hold, which is never due again, so nothing acts on them.
     *
     * @param array<string, int|string|null> $set
     * @return int 1 when it changed the hold, 0 when the hold is finished, gone or in another organization.
     * @throws DatastoreErrorException
     */
    protected function setOnUnfinished(int $holdId, array $set): int
    {
        $unfinished = $this->readHolds([
            ['column' => 'id', 'operator' => '=', 'value' => $holdId],
            ['column' => 'finishedAt', 'operator' => 'IS NULL', 'value' => []],
        ]);

        if ($unfinished === []) {
            return 0;
        }

        try {
            $this->serviceProvider->queryStrategy->update(
                $this->table,
                $this->tenantScoping->decorateCompoundKey(['id' => $holdId], $this->table),
                $set
            );
        } catch (RecordNotFoundException $e) {
            // The hold was deleted with its collaborator since the read.
            return 0;
        }

        return 1;
    }

    /**
     * The holds the conditions match in the caller's organization, by id,
     * selected whole from the table in one query and built through the
     * adapter. Nothing is read from or written to the model cache, and a
     * row that cannot be built throws.
     *
     * @param list<array{column: string, operator: string, value: mixed}> $clauses
     * @return list<MembershipHold>
     * @throws DatastoreErrorException
     */
    protected function readHolds(array $clauses): array
    {
        try {
            $this->initiateQuery(null, null, 'id', 'ASC', ['*'])
                ->buildConditions($this->scopedConditions([['type' => 'AND', 'clauses' => $clauses]]));
            $rows = $this->serviceProvider->queryStrategy->query($this->serviceProvider->queryBuilder);
        } catch (RecordNotFoundException $e) {
            // No row matched, so there is nothing to read.
            return [];
        }

        $holds = [];
        foreach ($rows as $row) {
            /** @var MembershipHold $hold */
            $hold = $this->modelAdapter->toModel((array) $row);
            $holds[] = $hold;
        }

        return $holds;
    }

    /**
     * The ids of the open holds in $holds whose cause one of $survivorHolds
     * also holds open at the same place, which the open-hold key would refuse
     * to have twice on one collaborator.
     *
     * @param list<MembershipHold> $holds
     * @param array<MembershipHold> $survivorHolds
     * @return list<int>
     */
    protected function clashingHoldIds(array $holds, array $survivorHolds): array
    {
        $held = [];
        foreach ($survivorHolds as $hold) {
            if ($hold->isOpen()) {
                $held[self::openKeyOf($hold)] = true;
            }
        }

        $ids = [];
        foreach ($holds as $hold) {
            if ($hold->isOpen() && isset($held[self::openKeyOf($hold)])) {
                $ids[] = $hold->getId();
            }
        }

        return $ids;
    }

    /**
     * What the open-hold key compares beside the collaborator: the place and
     * the cause's key, as open() writes it.
     */
    private static function openKeyOf(MembershipHold $hold): string
    {
        $cause = new MembershipCause(MembershipSource::from($hold->getSource()), $hold->getSourceId(), $hold->getDepth());

        return $hold->getPlaceType() . '|' . $hold->getPlaceId() . '|' . $cause->key();
    }

    /**
     * The row's fields as the JSON text the rowData column keeps.
     *
     * @param array<string, mixed> $rowData
     * @throws DatastoreErrorException When the fields cannot be encoded. Nothing is written.
     */
    protected function encodeRowData(array $rowData): string
    {
        try {
            return json_encode($rowData, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a datastore failure for the log or a JSON error response; never echoed as HTML.
            throw new DatastoreErrorException(\esc_html('A membership row\'s fields could not be kept on its hold: ' . $e->getMessage()));
        }
    }

    /**
     * An error as the hold keeps it, at most 255 characters.
     */
    private static function errorText(string $error): string
    {
        return mb_substr($error, 0, 255);
    }

    /**
     * A date as the database's date string, as the adapter stores it.
     */
    private static function dateString(?DateTimeInterface $date): ?string
    {
        return $date?->format('Y-m-d H:i:s');
    }

    /**
     * @param array<int|string> $ids
     * @return list<int>
     */
    private static function distinct(array $ids): array
    {
        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * @inheritDoc
     *
     * One insert through InsertIgnoringDuplicatesStrategy, as open() writes,
     * so the open-hold key refuses a second open hold of the cause.
     */
    public function reopen(MembershipHold $ended, MembershipCause $cause, DateTimeInterface $startedAt): int
    {
        if ($ended->isOpen()) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a programming error for the log or a JSON error response; never echoed as HTML.
            throw new \InvalidArgumentException(\esc_html('Only an ended hold can be put back, and hold ' . $ended->getId() . ' is still open.'));
        }

        $row = $this->datedAttributes($this->tenantScoping->decorateAttributes([
            'collaboratorId' => $ended->getCollaboratorId(),
            'placeType' => $ended->getPlaceType(),
            'placeId' => $ended->getPlaceId(),
            'source' => $cause->source->value,
            'sourceId' => $cause->sourceId,
            'depth' => $cause->depth,
            'startedAt' => self::dateString($startedAt),
            // The end it was given goes with it, so a put-back trial still
            // ends when it would have (fix S14-M3).
            'endsAt' => self::dateString($ended->getEndsAt()),
            'openKey' => $cause->key(),
            'restoredFromId' => $ended->getId(),
        ], $this->table));

        return $this->insertIgnoringDuplicates->insertIgnoringDuplicates($this->table->getName(), [$row]);
    }

    /**
     * @inheritDoc
     *
     * One select of at most one id, scoped to the organization, over the
     * org's open holds (open_end_index), narrowed by source and record, and
     * leaving out put-backs (round 3, ruling 5).
     */
    public function anyOpenAddedBy(string $source, int $sourceId): bool
    {
        try {
            $this->initiateQuery(1, null, 'id', 'ASC', ['id'])
                ->buildConditions($this->scopedConditions([['type' => 'AND', 'clauses' => [
                    ['column' => 'endedAt', 'operator' => 'IS NULL', 'value' => []],
                    ['column' => 'source', 'operator' => '=', 'value' => $source],
                    ['column' => 'sourceId', 'operator' => '=', 'value' => $sourceId],
                    // A put-back is left out, since undo never ends one.
                    ['column' => 'restoredFromId', 'operator' => 'IS NULL', 'value' => []],
                ]]]));
            $rows = $this->serviceProvider->queryStrategy->query($this->serviceProvider->queryBuilder);
        } catch (RecordNotFoundException $e) {
            // No open hold of this cause.
            return false;
        }

        return $rows !== [];
    }

    /**
     * @inheritDoc
     *
     * One select that counts the people in the grouped read
     * {@see openAddedBySelect()} builds, so it is scoped the same way.
     */
    public function countOpenAddedBy(string $source, int $sourceId): int
    {
        $grouped = $this->openAddedBySelect($source, $sourceId, null, 0, 0);

        try {
            /** @phpstan-ignore phpnomad.database.scope (the inner read is scoped by openAddedBySelect, and the count adds no condition) */
            $rows = $this->serviceProvider->queryStrategy->query(new RawSelect("SELECT COUNT(*) AS held FROM ({$grouped}) AS heldPeople"));
        } catch (RecordNotFoundException $e) {
            return 0;
        }

        return (int) (((array) ($rows[0] ?? []))['held'] ?? 0);
    }

    /**
     * @inheritDoc
     *
     * One select of collaborator ids, scoped to the organization, over the
     * org's open holds, narrowed by source and record, leaving out
     * put-backs, grouped by collaborator and ordered by id.
     */
    public function openAddedByCollaborators(string $source, int $sourceId, int $limit, int $offset = 0, int $afterId = 0): array
    {
        if ($limit < 1) {
            return [];
        }

        try {
            /** @phpstan-ignore phpnomad.database.scope (openAddedBySelect scopes the read to the organization) */
            $rows = $this->serviceProvider->queryStrategy->query(new RawSelect($this->openAddedBySelect($source, $sourceId, $limit, max(0, $offset), $afterId)));
        } catch (RecordNotFoundException $e) {
            return [];
        }

        return array_values(array_map(static fn($row): int => (int) ((array) $row)['collaboratorId'], $rows));
    }

    /**
     * The statement {@see openAddedByCollaborators()} runs and
     * {@see countOpenAddedBy()} counts: the org's open holds of the source
     * and record that are not put-backs, one row a collaborator.
     *
     * @throws DatastoreErrorException
     */
    protected function openAddedBySelect(string $source, int $sourceId, ?int $limit, int $offset, int $afterId): string
    {
        $clauses = [
            ['column' => 'endedAt', 'operator' => 'IS NULL', 'value' => []],
            ['column' => 'source', 'operator' => '=', 'value' => $source],
            ['column' => 'sourceId', 'operator' => '=', 'value' => $sourceId],
            // A put-back is left out, since it stands for a membership the
            // person had before.
            ['column' => 'restoredFromId', 'operator' => 'IS NULL', 'value' => []],
        ];
        if ($afterId > 0) {
            $clauses[] = ['column' => 'collaboratorId', 'operator' => '>', 'value' => $afterId];
        }

        try {
            $this->initiateQuery($limit, $offset, $limit === null ? null : 'collaboratorId', 'ASC', ['collaboratorId'])
                ->buildConditions($this->scopedConditions([['type' => 'AND', 'clauses' => $clauses]]));
            $this->serviceProvider->queryBuilder->groupBy('collaboratorId');

            return $this->serviceProvider->queryBuilder->build();
        } catch (QueryBuilderException $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a datastore failure for the log or a JSON error response; never echoed as HTML.
            throw new DatastoreErrorException(\esc_html('The people an enroller holds could not be read: ' . $e->getMessage()));
        }
    }

    /**
     * @inheritDoc
     *
     * One select of the holds at the place for the collaborators, scoped to
     * the organization, by id. Each row is built through the adapter for
     * its dates, and its dateCreated column says when it was written.
     */
    public function spansAt(MembershipPlace $place, array $collaboratorIds): array
    {
        $collaboratorIds = self::distinct($collaboratorIds);

        if ($collaboratorIds === []) {
            return [];
        }

        try {
            $this->initiateQuery(null, null, 'id', 'ASC', ['*'])
                ->buildConditions($this->scopedConditions([['type' => 'AND', 'clauses' => [
                    ['column' => 'placeType', 'operator' => '=', 'value' => $place->type],
                    ['column' => 'placeId', 'operator' => '=', 'value' => $place->id],
                    ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => $collaboratorIds],
                ]]]));
            $rows = $this->serviceProvider->queryStrategy->query($this->serviceProvider->queryBuilder);
        } catch (RecordNotFoundException $e) {
            // Nobody given has a hold there.
            return [];
        }

        $spans = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            /** @var MembershipHold $hold */
            $hold = $this->modelAdapter->toModel($row);
            $spans[$hold->getCollaboratorId()][] = new \Siren\Collaborators\Core\Models\MembershipHoldSpan(
                $hold->getCollaboratorId(),
                $hold->getStartedAt(),
                $hold->getEndedAt(),
                new DateTimeImmutable((string) $row['dateCreated']),
                $hold->getEndSource()
            );
        }
        ksort($spans);

        return $spans;
    }
}
