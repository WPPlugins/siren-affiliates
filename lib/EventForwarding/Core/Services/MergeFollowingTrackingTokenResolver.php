<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\EventForwarding\Core\Interfaces\TrackingTokenResolver;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * Resolves a tracking token by its signature (see
 * {@see SignedTrackingTokenResolver}), and follows it to the opportunity it was merged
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
 *
 * A token whose opportunity was retired because the shopper's data was erased
 * resolves to nothing, so the store's old cookie never links the erased
 * shopper back to their sales.
 */
class MergeFollowingTrackingTokenResolver implements TrackingTokenResolver
{
    /** The mapping type of a merge record, before its Property qualifier. */
    public const MERGED_TYPE = 'merged_opportunity';

    /** The most merges followed for one token, so a bad record can never loop. */
    public const MAX_HOPS = 10;

    /**
     * @param OpportunityDatastore|null $opportunities Finds erased opportunities. The container always supplies it.
     */
    public function __construct(
        protected SignedTrackingTokenResolver $tokens,
        protected MappingDatastore $mappings,
        protected ?OpportunityDatastore $opportunities = null
    ) {
    }

    public function resolveOpportunityId(string $token, ?int $propertyId = null): ?int
    {
        $opportunityId = $this->followMerges($token, $propertyId);

        return $opportunityId !== null && $this->isErased($opportunityId) ? null : $opportunityId;
    }

    /**
     * Whether the opportunity was retired when its shopper's data was erased.
     */
    protected function isErased(int $opportunityId): bool
    {
        if ($this->opportunities === null) {
            return false;
        }

        try {
            $opportunity = $this->opportunities->find($opportunityId);
        } catch (RecordNotFoundException | DatastoreErrorException $e) {
            return false;
        }

        return $opportunity instanceof Opportunity && $opportunity->isErased();
    }

    protected function followMerges(string $token, ?int $propertyId): ?int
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
