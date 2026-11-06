<?php

namespace Siren\Customers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Customers\Core\Kinds\CustomerRecordKind;
use Siren\Customers\Core\Models\CustomerParity;
use Siren\Mappings\Core\Models\Mapping;
use Siren\StoreRecords\Core\Models\StoreFact;
use Siren\StoreRecords\Service\Services\StoreIdentityService;

/**
 * Compares the older mapping rows with Siren's customer records, while both
 * are kept.
 *
 * - **Every binding** of a live opportunity to a collaborator must be a link
 *   from that opportunity's customer to the same collaborator.
 * - **Every store id** on a live opportunity Siren credited, or that is
 *   bound, must be an identity, and the opportunity must have a customer.
 *
 * It reports counts and opportunity ids only, never a store id, email or
 * name.
 */
class CustomerParityReport
{
    public function __construct(
        protected LegacyCustomerMappingPages $pages,
        protected LegacyCustomerMirror $mirror,
        protected CustomerLinkService $links,
        protected StoreIdentityService $identities,
        protected CustomerRecordKind $kind
    ) {
    }

    /**
     * @throws DatastoreErrorException
     */
    public function report(): CustomerParity
    {
        $parity = new CustomerParity();

        $this->pages->each(function (int $opportunityId, array $rows) use ($parity): void {
            /** @var list<Mapping> $rows */
            if (!$this->mirror->isLive($opportunityId)) {
                return;
            }

            $customerId = $this->mirror->customerOf($opportunityId);
            $linked = $customerId === null ? [] : $this->links->linksOf($customerId);
            $bound = false;

            foreach ($rows as $row) {
                if ($row->getExternalType() === CustomerLinkService::BINDING_TYPE) {
                    $bound = true;
                    $parity->countBinding($opportunityId, in_array((int) $row->getExternalId(), $linked, true));
                }
            }

            foreach ($rows as $row) {
                $storeId = LegacyCustomerMirror::storeIdOf($row);

                if ($storeId === null) {
                    // The row names no one, such as account `0`.
                    continue;
                }

                $identity = $this->identities->find($this->kind, new StoreFact(...$storeId));

                if ($identity === null && !$bound && !$this->mirror->referred($opportunityId)) {
                    // A visitor Siren never credited is no customer.
                    continue;
                }

                $parity->countStoreId($opportunityId, $identity !== null && $customerId !== null);
            }
        });

        return $parity;
    }
}
