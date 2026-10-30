<?php

namespace Siren\Customers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Mappings\Core\Models\Mapping;

/**
 * Builds Siren's customer records from the older mapping rows, once, for an
 * install or an org that had customers before the customer tables.
 *
 * Each store id on an opportunity Siren credited becomes an identity, and
 * each binding to a collaborator becomes a link from that opportunity's
 * customer. Two opportunities with one store id become one customer with
 * both. A guest bound with no store id becomes a customer with no identity.
 * Nothing is merged, the mapping rows stay as they were, and running it
 * again changes nothing.
 */
class CustomerMappingImport
{
    public function __construct(
        protected LegacyCustomerMappingPages $pages,
        protected LegacyCustomerMirror $mirror,
        protected CustomerParityReport $parity
    ) {
    }

    /**
     * @return array{opportunities: int, storeIds: int, links: int}
     * @throws DatastoreErrorException
     */
    public function run(): array
    {
        $counts = ['opportunities' => 0, 'storeIds' => 0, 'links' => 0];

        $this->pages->each(function (int $opportunityId, array $rows) use (&$counts): void {
            /** @var list<Mapping> $rows */
            $done = $this->mirror->importOpportunity($opportunityId, $rows);
            $counts['opportunities']++;
            $counts['storeIds'] += $done['storeIds'];
            $counts['links'] += $done['links'];
        });

        return $counts;
    }

    /**
     * Whether every binding and every eligible store id has its customer
     * record. See {@see CustomerParityReport}.
     *
     * @throws DatastoreErrorException
     */
    public function isComplete(): bool
    {
        return $this->parity->report()->isClean();
    }
}
