<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\EventForwarding\Core\Interfaces\TrackingTokenResolver;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;

/**
 * Resolves a tracking token, and follows it to the opportunity it was merged
 * into for the store that sent it.
 *
 * On a site that runs Siren itself, signing in merges the visitor's
 * opportunity into the customer's own and points the tracking cookie at the
 * one that is left. Cloud merges a connected site's customer the same way
 * (see {@see ForwardedCustomerOpportunity::settle()}), but the store's cookie
 * still holds the token of the opportunity that was merged away. Cloud keeps
 * a record of each such merge, kept to the store's Property, and this
 * follows it, so a later guest checkout or lead with the old token still
 * lands on the opportunity that is left.
 *
 * Only the Property that made the merge follows it. A token from any other
 * sender resolves as it did before.
 */
class MergeFollowingTrackingTokenResolver implements TrackingTokenResolver
{
    /** The mapping type of a merge record, before its Property qualifier. */
    public const MERGED_TYPE = 'merged_opportunity';

    /** The most merges followed for one token, so a bad record can never loop. */
    public const MAX_HOPS = 10;

    public function __construct(
        protected LeadingIdTrackingTokenResolver $tokens,
        protected MappingDatastore $mappings
    ) {
    }

    public function resolveOpportunityId(string $token, ?int $propertyId = null): ?int
    {
        $opportunityId = $this->tokens->resolveOpportunityId($token, $propertyId);

        if ($opportunityId === null || $propertyId === null) {
            return $opportunityId;
        }

        $type = self::recordType($propertyId);

        for ($hop = 0; $hop < self::MAX_HOPS; $hop++) {
            try {
                $record = $this->mappings->findUniqueByExternalIdentity((string) $opportunityId, $type, ForwardedCustomerOpportunity::LOCAL_TYPE);
            } catch (DatastoreErrorException | \LogicException $e) {
                return $opportunityId;
            }

            if (!$record instanceof Mapping || $record->getLocalId() === $opportunityId) {
                return $opportunityId;
            }

            $opportunityId = $record->getLocalId();
        }

        return $opportunityId;
    }

    /**
     * The mapping type of a Property's merge records: the opportunity that
     * is left is the local id, and the one merged away is the external id.
     */
    public static function recordType(int $propertyId): string
    {
        return ForwardedBinding::qualify(self::MERGED_TYPE, $propertyId);
    }
}
