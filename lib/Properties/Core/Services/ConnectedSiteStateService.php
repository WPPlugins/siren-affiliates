<?php

namespace Siren\Properties\Core\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Properties\Core\Datastores\ConnectedSiteState\Interfaces\ConnectedSiteStateDatastore;
use Siren\Properties\Core\Models\ConnectedSiteState;

/**
 * Keeps what Siren Cloud knows about each connected site: whether it
 * forwards, when it cut over, when it started deleting its local Siren data,
 * and when it last sent an event. One row per organization and Property.
 *
 * Neither a cutover nor a delete can be undone, so once a site reported one,
 * a later report without it keeps the earlier time: such a report never
 * writes the column, so a report racing the one that carries the time can't
 * clear it. The Connected sites screen relies on both to warn an admin
 * before a disconnect.
 */
class ConnectedSiteStateService
{
    /** The last event is written at most this often per site. */
    public const EVENT_STAMP_INTERVAL_SECONDS = 60;

    public function __construct(protected ConnectedSiteStateDatastore $states)
    {
    }

    /**
     * Stores a site's own report of its state.
     *
     * @throws DatastoreErrorException
     */
    public function report(int $orgId, int $propertyId, bool $forwarding, ?int $localDataDeletedAt, ?DateTime $now = null, ?int $cutOverAt = null): ConnectedSiteState
    {
        $attributes = [
            'forwarding' => $forwarding ? 1 : 0,
            'reportedAt' => ($now ?? new DateTime())->format('Y-m-d H:i:s'),
        ];

        // A report without a time leaves its column out, so it can never
        // write over a time another report stored meanwhile.
        if ($cutOverAt !== null) {
            $attributes['cutOverAt'] = (new DateTime())->setTimestamp($cutOverAt)->format('Y-m-d H:i:s');
        }

        if ($localDataDeletedAt !== null) {
            $attributes['localDataDeletedAt'] = (new DateTime())->setTimestamp($localDataDeletedAt)->format('Y-m-d H:i:s');
        }

        $this->write($orgId, $propertyId, $this->find($orgId, $propertyId), $attributes);

        return $this->find($orgId, $propertyId) ?? throw new DatastoreErrorException('The site\'s state was not stored.');
    }

    /**
     * Stamps the time Cloud took in an event from the site, at most once a
     * minute, so a busy site does not write a row for every event.
     *
     * @throws DatastoreErrorException
     */
    public function recordEvent(int $orgId, int $propertyId, ?DateTime $now = null): void
    {
        $now ??= new DateTime();
        $existing = $this->find($orgId, $propertyId);
        $last = $existing?->getLastEventAt();

        if ($last !== null && $now->getTimestamp() - $last->getTimestamp() < self::EVENT_STAMP_INTERVAL_SECONDS) {
            return;
        }

        $this->write($orgId, $propertyId, $existing, ['lastEventAt' => $now->format('Y-m-d H:i:s')]);
    }

    /**
     * @throws DatastoreErrorException
     */
    public function find(int $orgId, int $propertyId): ?ConnectedSiteState
    {
        /** @var array<int, mixed> $rows */
        $rows = $this->states->andWhere([
            ['column' => 'orgId', 'operator' => '=', 'value' => $orgId],
            ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
        ], 1);

        $row = $rows[0] ?? null;

        return $row instanceof ConnectedSiteState ? $row : null;
    }

    /**
     * Every site state in the org, keyed by Property id.
     *
     * @return array<int, ConnectedSiteState>
     * @throws DatastoreErrorException
     */
    public function forOrg(int $orgId): array
    {
        $states = [];

        /** @var array<int, mixed> $rows */
        $rows = $this->states->andWhere([['column' => 'orgId', 'operator' => '=', 'value' => $orgId]]);

        foreach ($rows as $row) {
            if ($row instanceof ConnectedSiteState) {
                $states[$row->getPropertyId()] = $row;
            }
        }

        return $states;
    }

    /**
     * Creates the row or updates it. Two requests can create the same row at
     * once. The one that loses updates the row the other created.
     *
     * @param array<string, mixed> $attributes
     * @throws DatastoreErrorException
     */
    protected function write(int $orgId, int $propertyId, ?ConnectedSiteState $existing, array $attributes): void
    {
        if ($existing === null) {
            try {
                $this->states->create(['orgId' => $orgId, 'propertyId' => $propertyId] + $attributes);

                return;
            } catch (DuplicateEntryException $e) {
                $existing = $this->find($orgId, $propertyId);

                if ($existing === null) {
                    throw $e;
                }
            }
        }

        try {
            $this->states->update($existing->getId(), $attributes);
        } catch (RecordNotFoundException $e) {
            // The row already holds these values.
        }
    }
}
