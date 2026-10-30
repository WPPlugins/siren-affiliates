<?php

namespace Siren\Customers\Service\Sources;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Customers\Core\Interfaces\CustomerDataSource;
use Siren\Customers\Core\Models\CustomerDataItem;
use Siren\Customers\Core\Models\CustomerDataSubject;
use Siren\Customers\Core\Models\CustomerErasureOutcome;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * The shopper's opportunities: when Siren first and last saw them.
 *
 * Erasure keeps each opportunity, because the merchant's sales and
 * commissions point at it, and retires it ({@see Opportunity::STATUS_ERASED}).
 * A retired opportunity is never found again: a browser that still holds its
 * cookie or token, or a store that still names it, starts a new opportunity
 * instead. That is what keeps an erased shopper from being linked back to
 * their old sales.
 */
class OpportunityActivitySource implements CustomerDataSource
{
    public function __construct(protected OpportunityDatastore $opportunities)
    {
    }

    public static function getId(): string
    {
        return 'opportunities';
    }

    /**
     * @throws DatastoreErrorException
     */
    public function export(CustomerDataSubject $subject): array
    {
        $items = [];

        foreach ($this->opportunitiesOf($subject) as $opportunity) {
            $items[] = new CustomerDataItem(
                'siren-customer-activity',
                'Referral program: activity',
                'opportunity-' . $opportunity->getId(),
                [
                    'Activity record' => (string) $opportunity->getId(),
                    'First seen' => $opportunity->getCreatedDate()->format('Y-m-d H:i:s'),
                    'Last seen' => $opportunity->getLastTriggered()->format('Y-m-d H:i:s'),
                ]
            );
        }

        return $items;
    }

    public function erase(CustomerDataSubject $subject): CustomerErasureOutcome
    {
        $retired = 0;

        try {
            foreach ($this->opportunitiesOf($subject) as $opportunity) {
                if ($opportunity->isErased()) {
                    continue;
                }

                $this->opportunities->update($opportunity->getId(), ['status' => Opportunity::STATUS_ERASED]);
                $retired++;
            }
        } catch (DatastoreErrorException $e) {
            return CustomerErasureOutcome::failure('Siren could not retire this customer\'s activity records. Send the request again to finish it.');
        }

        return new CustomerErasureOutcome($retired);
    }

    /**
     * @return list<Opportunity>
     * @throws DatastoreErrorException
     */
    protected function opportunitiesOf(CustomerDataSubject $subject): array
    {
        $found = [];

        foreach (array_chunk($subject->getOpportunityIds(), 100) as $chunk) {
            /** @var list<Opportunity> $opportunities */
            $opportunities = $this->opportunities->andWhere([
                ['column' => 'id', 'operator' => 'IN', 'value' => $chunk],
            ]);

            $found = array_merge($found, $opportunities);
        }

        return $found;
    }
}
