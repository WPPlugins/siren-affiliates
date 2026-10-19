<?php

namespace Siren\Memberships\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Memberships\Core\Datastores\MembershipProperty\Interfaces\MembershipPropertyDatastore;
use Siren\Memberships\Core\Models\MembershipProperty;

/**
 * Manages which properties a membership may access.
 *
 * The grant set is the member's property-level authorization boundary within an
 * org. The rule is deliberately simple and fail-safe:
 *
 *  - NO rows for a membership  → unrestricted (every property in the org).
 *  - ANY rows for a membership → restricted to exactly those properties.
 *
 * So {@see accessibleFor} returns `null` for an unrestricted member and an
 * explicit id list for a restricted one — the same shape
 * {@see \Siren\Properties\Core\Interfaces\PropertyContextProvider::setAccessiblePropertyIds}
 * consumes, where `null` means "no property filter."
 *
 * All reads and writes run through the tenant-scoped datastore, so every query
 * is implicitly bound to the current org. Mutations resolve the target row's id
 * from a scoped read and delete by that id, never by an unscoped `deleteWhere`.
 */
class MembershipPropertyService
{
    protected MembershipPropertyDatastore $grants;

    public function __construct(MembershipPropertyDatastore $grants)
    {
        $this->grants = $grants;
    }

    /**
     * The property ids a membership may access, or null when unrestricted.
     *
     * @param int $membershipId
     * @return int[]|null Null = unrestricted (org-wide); a list = restricted to those properties.
     * @throws DatastoreErrorException
     */
    public function accessibleFor(int $membershipId): ?array
    {
        $rows = $this->grantsFor($membershipId);

        if (empty($rows)) {
            return null;
        }

        return array_values(array_unique(array_map(
            static fn(MembershipProperty $row): int => $row->getPropertyId(),
            $rows
        )));
    }

    /**
     * Replaces a membership's grant set wholesale.
     *
     * An empty list clears all grants — restoring unrestricted (org-wide) access.
     * Idempotent: rows already present are left untouched, so unchanged grants
     * don't churn their created timestamps.
     *
     * @param int $membershipId
     * @param int[] $propertyIds
     * @throws DatastoreErrorException
     */
    public function setFor(int $membershipId, array $propertyIds): void
    {
        $desired = array_values(array_unique(array_map('intval', $propertyIds)));

        $existing = [];
        foreach ($this->grantsFor($membershipId) as $row) {
            $existing[$row->getPropertyId()] = $row->getId();
        }

        // Revoke properties no longer desired (delete by resolved primary key).
        foreach ($existing as $propertyId => $rowId) {
            if (!in_array($propertyId, $desired, true)) {
                $this->grants->delete($rowId);
            }
        }

        // Grant newly desired properties.
        foreach ($desired as $propertyId) {
            if (!array_key_exists($propertyId, $existing)) {
                $this->grants->create([
                    'membershipId' => $membershipId,
                    'propertyId' => $propertyId,
                ]);
            }
        }
    }

    /**
     * Grants a single property to a membership. No-op if already granted.
     *
     * @throws DatastoreErrorException
     */
    public function grant(int $membershipId, int $propertyId): void
    {
        foreach ($this->grantsFor($membershipId) as $row) {
            if ($row->getPropertyId() === $propertyId) {
                return;
            }
        }

        $this->grants->create([
            'membershipId' => $membershipId,
            'propertyId' => $propertyId,
        ]);
    }

    /**
     * Revokes a single property from a membership. No-op if not granted.
     *
     * Revoking the member's last remaining grant returns them to unrestricted
     * (org-wide) access — the "no rows = all" rule. Callers that need a member
     * locked to a specific set should use {@see setFor}.
     *
     * @throws DatastoreErrorException
     */
    public function revoke(int $membershipId, int $propertyId): void
    {
        foreach ($this->grantsFor($membershipId) as $row) {
            if ($row->getPropertyId() === $propertyId) {
                $this->grants->delete($row->getId());
                return;
            }
        }
    }

    /**
     * All grant rows for a membership in the current org.
     *
     * @param int $membershipId
     * @return MembershipProperty[]
     * @throws DatastoreErrorException
     */
    protected function grantsFor(int $membershipId): array
    {
        $rows = $this->grants->where([
            [
                'type' => 'AND',
                'clauses' => [
                    ['column' => 'membershipId', 'operator' => '=', 'value' => $membershipId],
                ],
            ],
        ]);

        return array_values(array_filter(
            $rows,
            static fn($row): bool => $row instanceof MembershipProperty
        ));
    }
}
