<?php

namespace Siren\Organizations\Service\Services;

use DateTimeZone;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Events\OrgSettingChanged;
use Siren\Organizations\Core\Events\OrgUpdated;
use Siren\Organizations\Core\Exceptions\InvalidOrgTimeZoneException;
use Siren\Organizations\Core\Models\Org;

/**
 * Sets the zone an organization reads its days in.
 *
 * Only reads use it. Every moment stays stored in UTC, so a change moves nothing
 * stored and restates which day each moment falls on, in every period. A zone
 * must be a current IANA name, so "EST", "+05:00" and a misspelling are refused
 * rather than read as UTC later without anyone noticing.
 */
class OrgTimeZoneChanger
{
    public function __construct(
        protected OrgDatastore $orgs,
        protected EventStrategy $events,
    ) {
    }

    /**
     * @throws InvalidOrgTimeZoneException When the value isn't an IANA name.
     */
    public function normalize(mixed $timeZone): string
    {
        if (!is_string($timeZone) || !in_array($timeZone, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidOrgTimeZoneException('Choose a time zone from the list, such as America/New_York.');
        }

        return $timeZone;
    }

    /**
     * @throws InvalidOrgTimeZoneException When the value isn't an IANA name.
     * @throws RecordNotFoundException When the org does not exist.
     * @throws DatastoreErrorException When the org can't be read or written.
     */
    public function change(int $orgId, mixed $timeZone): Org
    {
        $zone = $this->normalize($timeZone);
        $before = $this->find($orgId);

        if ($before->getTimeZone() === $zone) {
            return $before;
        }

        $this->orgs->update($orgId, ['timeZone' => $zone]);
        $after = $this->find($orgId);
        $this->events->broadcast(new OrgUpdated($after));
        $this->events->broadcast(new OrgSettingChanged(OrgSettingChanged::TIME_ZONE, ['timeZone' => (string) $after->getTimeZone()]));

        return $after;
    }

    /**
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    protected function find(int $orgId): Org
    {
        $org = $this->orgs->find($orgId);

        if (!$org instanceof Org) {
            throw new DatastoreErrorException('The org record has an unexpected shape.');
        }

        return $org;
    }
}
