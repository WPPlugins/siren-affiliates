<?php

namespace Siren\Properties\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastore;
use Siren\Properties\Core\Events\PropertyCreated;
use Siren\Properties\Core\Events\PropertyUpdated;
use Siren\Properties\Core\Models\Property;

/**
 * Creates and lists an org's properties.
 *
 * The org comes from the tenant context (the tenant-scoped datastore stamps
 * orgId on create and filters reads), so callers never pass an orgId — they
 * operate within the authenticated org exactly like every other SaaS resource.
 *
 * Every Property it creates is announced with {@see PropertyCreated}, so the
 * Property's activity starts with its creation, and every change with
 * {@see PropertyUpdated}.
 */
class PropertyService
{
    public function __construct(
        private readonly PropertyDatastore $properties,
        private readonly ?EventStrategy $events = null,
    ) {
    }

    /**
     * @throws DatastoreErrorException
     */
    public function create(string $name, string $siteUrl, string $platform = 'wordpress', ?string $activationId = null): Property
    {
        /** @var Property $property */
        $property = $this->properties->create([
            'name' => $name,
            'siteUrl' => $siteUrl,
            // Retired: a Property has no platform of its own, and what it
            // connects to is read from its integrations. The column stays one
            // release so a rollback finds it, and nothing reads it. The
            // $platform argument is accepted and ignored for older callers.
            'platform' => '',
            'activationId' => $activationId,
            'status' => 'active',
        ]);

        $this->events?->broadcast(new PropertyCreated($property->getId()));

        return $property;
    }

    /**
     * Every property in the current org.
     *
     * @return Property[]
     * @throws DatastoreErrorException
     */
    public function all(): array
    {
        /** @var Property[] $properties */
        $properties = $this->properties->andWhere([]);

        return $properties;
    }

    /**
     * One page of the current org's properties, oldest first.
     *
     * @param int<1, max> $number
     * @param int<1, max>|null $offset
     * @return Property[]
     * @throws DatastoreErrorException
     */
    public function page(int $number, ?int $offset): array
    {
        /** @var Property[] $properties */
        $properties = $this->properties->andWhere([], $number, $offset, 'id', 'ASC');

        return $properties;
    }

    /**
     * One page of the current org's properties that match a search and lie
     * inside a set, oldest first.
     *
     * The search matches the name or the address. A null set means every
     * Property. An empty set matches none.
     *
     * @param int[]|null $propertyIds
     * @param int<1, max> $number
     * @param int<1, max>|null $offset
     * @return Property[]
     * @throws DatastoreErrorException
     */
    public function pageMatching(string $search, ?array $propertyIds, int $number, ?int $offset): array
    {
        if ($propertyIds === []) {
            return [];
        }

        /** @var Property[] $properties */
        $properties = $this->properties->where($this->matching($search, $propertyIds), $number, $offset, 'id', 'ASC');

        return $properties;
    }

    /**
     * How many of the current org's properties match a search and lie inside a set.
     *
     * @param int[]|null $propertyIds
     * @throws DatastoreErrorException
     */
    public function countMatching(string $search, ?array $propertyIds): int
    {
        if ($propertyIds === []) {
            return 0;
        }

        return $this->properties->countWhere($this->matching($search, $propertyIds));
    }

    /**
     * Changes a Property's name, address and status.
     *
     * A change is announced with {@see PropertyUpdated}, so it shows in the
     * Property's activity. Saving the values it already has writes nothing.
     *
     * @throws DatastoreErrorException
     */
    public function update(int $propertyId, string $name, string $siteUrl, string $status): Property
    {
        /** @var Property $current */
        $current = $this->properties->find($propertyId);

        if ($current->getName() === $name && $current->getSiteUrl() === $siteUrl && $current->getStatus() === $status) {
            return $current;
        }

        $this->properties->update($propertyId, [
            'name' => $name,
            'siteUrl' => $siteUrl,
            'status' => $status,
        ]);

        /** @var Property $property */
        $property = $this->properties->find($propertyId);

        $this->events?->broadcast(new PropertyUpdated($propertyId));

        return $property;
    }

    /**
     * The condition groups for a search inside a set of Properties.
     *
     * @param int[]|null $propertyIds
     * @return array<int, array{type: string, clauses: array<int, array{column: string, operator: string, value: mixed}>}>
     */
    private function matching(string $search, ?array $propertyIds): array
    {
        $groups = [];

        if ($propertyIds !== null) {
            $groups[] = ['type' => 'AND', 'clauses' => [
                ['column' => 'id', 'operator' => 'IN', 'value' => array_values(array_map('intval', $propertyIds))],
            ]];
        }

        $search = trim($search);

        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $groups[] = ['type' => 'OR', 'clauses' => [
                ['column' => 'name', 'operator' => 'LIKE', 'value' => $like],
                ['column' => 'siteUrl', 'operator' => 'LIKE', 'value' => $like],
            ]];
        }

        return $groups;
    }

    /**
     * How many properties the current org has.
     *
     * @throws DatastoreErrorException
     */
    public function count(): int
    {
        return $this->properties->countAndWhere([]);
    }

    /**
     * The address of the site a referral link should point at: the org's first
     * active connected site, or its first site with an address when none is
     * active. Null when the org has connected no site.
     *
     * The collaborator portal prefills its link generator with this. It is one
     * public address, not the property list, which stays staff only.
     *
     * @throws DatastoreErrorException
     */
    public function primarySiteUrl(): ?string
    {
        $fallback = null;

        foreach ($this->all() as $property) {
            $siteUrl = trim($property->getSiteUrl());

            if ($siteUrl === '') {
                continue;
            }

            if ($property->getStatus() === 'active') {
                return $siteUrl;
            }

            $fallback ??= $siteUrl;
        }

        return $fallback;
    }

    /**
     * Finds the property for a site URL in the current org, creating it if absent.
     *
     * A connected WordPress site IS a property — its domain identifies it — so
     * the first time a site ingests we materialize a property for it and reuse
     * that property on every subsequent event. Matched on the exact siteUrl
     * within the org (the datastore is tenant-scoped), so two orgs connecting the
     * same domain get their own property.
     *
     * A brand-new site ingesting two events concurrently could race and create
     * two properties for the same domain; the window is a few milliseconds on the
     * very first connect and both rows point at the same site, so it is tolerated
     * rather than guarded with a unique constraint that would also bind
     * hand-created properties.
     *
     * @throws DatastoreErrorException
     */
    public function findOrCreateBySiteUrl(string $siteUrl, string $name, string $platform = 'wordpress'): Property
    {
        $existing = $this->properties->andWhere(
            [['column' => 'siteUrl', 'operator' => '=', 'value' => $siteUrl]],
            1
        );

        if (!empty($existing) && $existing[0] instanceof Property) {
            return $existing[0];
        }

        return $this->create($name, $siteUrl, $platform);
    }

    /**
     * Whether the property belongs to the current org.
     *
     * The datastore is tenant-scoped, so a find that resolves proves the row is
     * in this org; a not-found means it either doesn't exist or belongs to
     * another org — indistinguishable, and deliberately so.
     *
     * @throws DatastoreErrorException
     */
    public function belongsToCurrentOrg(int $propertyId): bool
    {
        try {
            $this->properties->find($propertyId);

            return true;
        } catch (RecordNotFoundException) {
            return false;
        }
    }
}
