<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;

/**
 * Which stores have activity on an opportunity in Cloud.
 *
 * Opportunities carry no Property of their own, but what happens on them
 * does. An engagement is stamped with the Property of the store whose event
 * wrote it, such as the referral visit a connected store forwarded, and a
 * conversion with the Property of the store whose sale earned it. This
 * reads those stamps across every Property in the organization, whatever
 * the current request may read, because it decides where one store's
 * customer goes.
 *
 * A row no Property stamped, such as one an organization-wide sender wrote,
 * counts as another store's, so a check built on this fails closed.
 */
class OpportunityStoreActivity
{
    public function __construct(
        protected EngagementDatastore $engagements,
        protected ConversionDatastore $conversions,
        protected PropertyContextProvider $properties
    ) {
    }

    /**
     * Whether the store has activity on the opportunity, and whether anyone
     * else has: another store, or a writer no Property stamped.
     *
     * @return array{this: bool, other: bool}
     * @throws DatastoreErrorException
     */
    public function of(int $opportunityId, int $propertyId): array
    {
        return $this->properties->withUnrestrictedReads(function () use ($opportunityId, $propertyId): array {
            $onOpportunity = [['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId]];
            $byThis = $this->engagements->countAndWhere(array_merge($onOpportunity, [['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId]])) > 0;
            $other = $this->engagements->countAndWhere(array_merge($onOpportunity, [['column' => 'propertyId', 'operator' => '!=', 'value' => $propertyId]])) > 0
                || $this->engagements->countAndWhere(array_merge($onOpportunity, [['column' => 'propertyId', 'operator' => 'IS NULL', 'value' => []]])) > 0;

            /** @var array<int, Engagement> $engagements */
            $engagements = $this->engagements->andWhere($onOpportunity);
            $engagementIds = array_map(fn(Engagement $engagement) => $engagement->getId(), $engagements);

            if ($engagementIds !== []) {
                $earned = [['column' => 'engagementId', 'operator' => 'IN', 'value' => $engagementIds]];
                $byThis = $byThis || $this->conversions->countAndWhere(array_merge($earned, [['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId]])) > 0;
                $other = $other
                    || $this->conversions->countAndWhere(array_merge($earned, [['column' => 'propertyId', 'operator' => '!=', 'value' => $propertyId]])) > 0
                    || $this->conversions->countAndWhere(array_merge($earned, [['column' => 'propertyId', 'operator' => 'IS NULL', 'value' => []]])) > 0;
            }

            return ['this' => $byThis, 'other' => $other];
        });
    }
}
