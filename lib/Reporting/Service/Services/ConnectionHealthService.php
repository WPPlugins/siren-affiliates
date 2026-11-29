<?php

namespace Siren\Reporting\Service\Services;

use DateTimeImmutable;
use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Reporting\Core\Events\ConnectionMarkedBroken;
use Siren\Reporting\Core\Interfaces\ConnectionHealthDatastore;
use Siren\Reporting\Core\Interfaces\ConnectionHealthProbes;
use Siren\Reporting\Core\Interfaces\PropertyActivity;
use Siren\Reporting\Core\Models\ConnectionHealth;
use Siren\Reporting\Core\Models\ProbeFinding;
use Siren\Reporting\Core\Models\WatchedConnection;
use Throwable;

/**
 * Watches the current organization's connections and checks the idle ones.
 *
 * The scan runs every hour and only reads when each connection last had
 * activity. A connection with activity in the last day is never probed, and
 * any record it had is removed. A connection idle for more than a day is
 * probed, then again only after each further day of idleness, and what the
 * probes found is recorded:
 *
 *  - broken: a probe found a fault.
 *  - ok: a probe checked and found nothing wrong. Just a slow day.
 *  - unknown: no probe can check this kind of connection, or none could tell.
 *
 * Only broken is shown. An unknown result is kept so the connection is not
 * probed again within a day, and nothing about it is shown: Siren cannot
 * tell a slow day from a fault there.
 *
 * A connection that breaks raises
 * {@see \Siren\Reporting\Core\Events\ConnectionMarkedBroken} once per break,
 * after the record is saved. A break starts when a probe finds broken and no break is recorded: a new
 * record, or one whose last finding other than unknown was ok. An unknown
 * finding neither starts nor ends a break, so broken, unknown, broken is one
 * break. The record notes the break with a conditional update
 * ({@see ConnectionHealthDatastore::claimBreak()}), and only the scan that
 * wins it raises the event, so two scans at once raise it once. A connection
 * that stays broken, or moves to ok or unknown, raises nothing. A listener that
 * throws never stops the scan: the service logs an error naming the
 * connection's identity, its record id and the failure, keeps the record
 * broken, and goes on to the next connection. The dashboard still shows the
 * break.
 */
class ConnectionHealthService
{
    /** How long a connection may go without activity before it is probed, and between probes. */
    public const IDLE_SECONDS = 86400;

    public function __construct(
        protected ConnectionHealthProbes $probes,
        protected PropertyActivity $activity,
        protected ConnectionHealthDatastore $records,
        protected LoggerStrategy $logger,
        protected EventStrategy $events
    ) {
    }

    /**
     * Checks the connections that went idle, and clears the records of those
     * with activity again.
     *
     * @return array{probed: list<string>, cleared: list<string>} The connections it probed and cleared, by identity.
     * @throws DatastoreErrorException
     */
    public function scan(?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        [$connections, $complete] = $this->watched($now);
        $records = $this->recordsByIdentity();
        $probed = [];
        $cleared = [];

        foreach ($connections as $identity => $connection) {
            $record = $records[$identity] ?? null;
            unset($records[$identity]);

            if (!$connection->isIdle($now, self::IDLE_SECONDS)) {
                if ($record !== null) {
                    $this->records->delete($record->getId());
                    $cleared[] = $identity;
                }
                continue;
            }

            // An idle connection is probed again only after another day of idleness.
            if ($record !== null && $now->getTimestamp() - $record->getCheckedAt()->getTimestamp() < self::IDLE_SECONDS) {
                continue;
            }

            $this->record($connection, $this->probe($connection, $now), $record, $now);
            $probed[] = $identity;
        }

        // A record whose connection is gone goes too, unless a source could
        // not list its connections this time.
        if ($complete) {
            foreach ($records as $identity => $gone) {
                $this->records->delete($gone->getId());
                $cleared[] = $identity;
            }
        }

        return ['probed' => $probed, 'cleared' => $cleared];
    }

    /**
     * Every connection with when it last had activity, and what its last
     * check found, for a connection's screen. An unknown result is left out.
     *
     * @return list<array{kind: string, source: string, name: string, propertyId: int|null, propertyName: string, lastActivityAt: string|null, check: array{status: string, reason: string|null, checkedAt: string}|null}>
     * @throws DatastoreErrorException
     */
    public function overview(?DateTimeImmutable $now = null): array
    {
        [$connections] = $this->watched($now ?? new DateTimeImmutable());
        $records = $this->recordsByIdentity();
        $overview = [];

        foreach ($connections as $identity => $connection) {
            $record = $records[$identity] ?? null;

            $overview[] = [
                'kind' => $connection->kind,
                'source' => $connection->source,
                'name' => $connection->name,
                'propertyId' => $connection->propertyId,
                'propertyName' => $connection->propertyName,
                'lastActivityAt' => $connection->lastActivityAt?->format(DateTimeInterface::ATOM),
                'check' => $record === null || $record->getStatus() === ConnectionHealth::STATUS_UNKNOWN ? null : [
                    'status' => $record->getStatus(),
                    'reason' => $record->getReason(),
                    'checkedAt' => $record->getCheckedAt()->format(DateTimeInterface::ATOM),
                ],
            ];
        }

        return $overview;
    }

    /**
     * The idle connections a probe found broken, for the dashboard. Read
     * from the records alone.
     *
     * @return list<array{kind: string, source: string, name: string, propertyId: int|null, propertyName: string, status: string, reason: string|null, lastActivityAt: string|null, checkedAt: string}>
     * @throws DatastoreErrorException
     */
    public function problems(): array
    {
        $problems = [];

        foreach ($this->recordsByIdentity() as $record) {
            if ($record->getStatus() !== ConnectionHealth::STATUS_BROKEN) {
                continue;
            }

            $problems[] = [
                'kind' => $record->getKind(),
                'source' => $record->getSource(),
                'name' => $record->getName(),
                'propertyId' => $record->getPropertyId(),
                'propertyName' => $record->getPropertyName(),
                'status' => $record->getStatus(),
                'reason' => $record->getReason(),
                'lastActivityAt' => $record->getLastActivityAt()?->format(DateTimeInterface::ATOM),
                'checkedAt' => $record->getCheckedAt()->format(DateTimeInterface::ATOM),
            ];
        }

        return $problems;
    }

    /**
     * Every watched connection, with the latest of its own activity and its
     * store's sales and visits.
     *
     * @return array{0: array<string, WatchedConnection>, 1: bool} By identity, and whether every source answered.
     * @throws DatastoreErrorException
     */
    protected function watched(DateTimeImmutable $now): array
    {
        $connections = [];
        $complete = true;

        foreach ($this->probes->sources() as $source) {
            try {
                foreach ($source->connections($now) as $connection) {
                    $connections[$connection->identity()] = $connection;
                }
            } catch (Throwable $e) {
                $complete = false;
                $this->logger->warning('A connection source could not list its connections, so their records stay as they are.', [
                    'source' => $source::class,
                    'reason' => $e->getMessage(),
                ]);
            }
        }

        $propertyIds = array_values(array_unique(array_filter(array_map(
            fn(WatchedConnection $connection): ?int => $connection->propertyId,
            array_values($connections)
        ), fn(?int $id): bool => $id !== null)));
        $latest = $this->activity->latest($propertyIds);

        foreach ($connections as $identity => $connection) {
            if ($connection->propertyId !== null) {
                $connections[$identity] = $connection->withActivity($latest[$connection->propertyId] ?? null);
            }
        }

        return [$connections, $complete];
    }

    /**
     * Runs every probe on an idle connection. Broken wins, then ok. When none
     * can tell, the connection's state is unknown.
     */
    protected function probe(WatchedConnection $connection, DateTimeImmutable $now): ProbeFinding
    {
        $ok = null;

        foreach ($this->probes->probes() as $probe) {
            try {
                $finding = $probe->probe($connection, $now);
            } catch (Throwable $e) {
                $this->logger->warning('A connection probe could not run, so it says nothing this time.', [
                    'probe' => $probe::class,
                    'connection' => $connection->identity(),
                    'reason' => $e->getMessage(),
                ]);
                continue;
            }

            if ($finding === null) {
                continue;
            }

            if ($finding->status === ConnectionHealth::STATUS_BROKEN) {
                return $finding;
            }

            $ok ??= $finding;
        }

        return $ok ?? new ProbeFinding(ConnectionHealth::STATUS_UNKNOWN);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function record(WatchedConnection $connection, ProbeFinding $finding, ?ConnectionHealth $record, DateTimeImmutable $now): void
    {
        $attributes = [
            'propertyId' => $connection->propertyId,
            'propertyName' => $connection->propertyName,
            'source' => $connection->source,
            'name' => $connection->name,
            'status' => $finding->status,
            'reason' => $finding->reason,
            'lastActivityAt' => $connection->lastActivityAt?->format('Y-m-d H:i:s'),
            'checkedAt' => $now->format('Y-m-d H:i:s'),
        ];

        // Ok ends the break. Unknown says nothing, so a break stays recorded.
        if ($finding->status === ConnectionHealth::STATUS_OK) {
            $attributes['brokenSince'] = null;
        }

        $wasBroken = $record !== null && $record->getStatus() === ConnectionHealth::STATUS_BROKEN;

        if ($record !== null) {
            $this->records->update($record->getId(), $attributes);
            $recordId = $record->getId();
        } else {
            $created = $this->records->create(['kind' => $connection->kind, 'connectionKey' => $connection->key] + $attributes);

            if (!$created instanceof ConnectionHealth) {
                throw new DatastoreErrorException('The connection health record was saved, but the store gave back no record for it.');
            }

            $recordId = $created->getId();
        }

        if ($finding->status !== ConnectionHealth::STATUS_BROKEN) {
            return;
        }

        // Only the scan that records the break announces it, so two scans at
        // once announce it once. A record saved broken before breaks were
        // recorded is claimed quietly: the deploy sends no alert for a break
        // that began before it.
        // A claim that fails loses this break's alert, because the record is
        // saved broken already and the next scan takes it for an old break. So
        // the failure is logged with what it lost, and the scan goes on.
        try {
            $claimed = $this->records->claimBreak($recordId, $now->getTimestamp());
        } catch (Throwable $e) {
            $this->logger->error('A broken connection could not be claimed, so its alert is lost and the scan goes on: ' . $e->getMessage(), [
                'connection' => $connection->identity(),
                'recordId' => $recordId,
                'exceptionClass' => $e::class,
                'exception' => $e,
            ]);

            return;
        }

        if ($claimed && !$wasBroken) {
            $this->announceBroken($connection, $finding, $recordId, $now);
        }
    }

    /**
     * Raises {@see ConnectionMarkedBroken} for a connection that just moved
     * into broken. The record is saved already, so a listener that throws
     * leaves the break shown and the scan going.
     */
    protected function announceBroken(WatchedConnection $connection, ProbeFinding $finding, int $recordId, DateTimeImmutable $now): void
    {
        try {
            $this->events->broadcast(new ConnectionMarkedBroken(
                $recordId,
                $connection->kind,
                $connection->source,
                $connection->name,
                $connection->propertyId,
                $connection->propertyName,
                $finding->reason,
                $now->format('Y-m-d H:i:s')
            ));
        } catch (Throwable $e) {
            $this->logger->error('A listener failed on a broken connection, so the scan goes on: ' . $e->getMessage(), [
                'connection' => $connection->identity(),
                'recordId' => $recordId,
                'exceptionClass' => $e::class,
                'exception' => $e,
            ]);
        }
    }

    /**
     * @return array<string, ConnectionHealth>
     * @throws DatastoreErrorException
     */
    protected function recordsByIdentity(): array
    {
        /** @var list<ConnectionHealth> $records */
        $records = array_values($this->records->andWhere([], null, null, 'id', 'ASC'));
        $byIdentity = [];

        foreach ($records as $record) {
            $byIdentity[$record->getKind() . '|' . $record->getConnectionKey()] = $record;
        }

        return $byIdentity;
    }
}
