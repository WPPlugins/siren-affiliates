<?php

namespace Siren\Customers\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\StoreRecords\Core\Models\MergeResult;

/**
 * A merchant merged Siren customers into one. The survivor now holds every
 * identity, opportunity link and sale link of the merged customers, which
 * point to it through `mergedIntoId`. The opportunities themselves are
 * linked, never merged.
 *
 * It names the collaborators who are no longer linked, when the merchant
 * kept only some of them. It never carries a name or an email.
 */
final class CustomersMerged implements Event
{
    /**
     * @param list<int> $unlinkedCollaboratorIds
     */
    public function __construct(
        private readonly MergeResult $result,
        private readonly array $unlinkedCollaboratorIds = []
    ) {
    }

    public function getResult(): MergeResult
    {
        return $this->result;
    }

    public function getSurvivorId(): int
    {
        return $this->result->survivor->getId();
    }

    /**
     * @return list<int>
     */
    public function getMergedIds(): array
    {
        return $this->result->mergedIds();
    }

    /**
     * @return list<int>
     */
    public function getUnlinkedCollaboratorIds(): array
    {
        return $this->unlinkedCollaboratorIds;
    }

    public static function getId(): string
    {
        return 'customers_merged';
    }
}
