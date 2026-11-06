<?php

namespace Siren\Inbound\Service\CustomerData;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Customers\Core\Interfaces\CustomerDataSource;
use Siren\Customers\Core\Models\CustomerDataSubject;
use Siren\Customers\Core\Models\CustomerErasureOutcome;
use Siren\Inbound\Core\Datastores\SiteCheck\Interfaces\SiteCheckDatastore;
use Siren\Inbound\Core\Models\SiteCheck;

/**
 * Site checks that name a shopper's opportunity.
 *
 * A site check is the merchant's own visit to their site, made to prove the
 * tracking works. It keeps the page's origin and the test opportunity the
 * visit opened, and nothing about the person. Anyone who opened the check
 * link while it worked could have made that visit, so a shopper's erasure
 * deletes the checks on their opportunities. There is nothing to export.
 */
class SiteChecksCustomerDataSource implements CustomerDataSource
{
    public function __construct(protected SiteCheckDatastore $checks)
    {
    }

    public static function getId(): string
    {
        return 'site-checks';
    }

    public function export(CustomerDataSubject $subject): array
    {
        return [];
    }

    public function erase(CustomerDataSubject $subject): CustomerErasureOutcome
    {
        $removed = 0;

        try {
            foreach (array_chunk($subject->getOpportunityIds(), 100) as $chunk) {
                /** @var list<SiteCheck> $checks */
                $checks = $this->checks->andWhere([
                    ['column' => 'opportunityId', 'operator' => 'IN', 'value' => $chunk],
                ]);

                foreach ($checks as $check) {
                    $this->checks->delete($check->getId());
                    $removed++;
                }
            }
        } catch (DatastoreErrorException $e) {
            return CustomerErasureOutcome::failure('Siren could not clear this customer from site checks. Send the request again to finish it.');
        }

        return new CustomerErasureOutcome($removed);
    }
}
