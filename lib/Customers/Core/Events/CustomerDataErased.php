<?php

namespace Siren\Customers\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A shopper's data was erased at the merchant's request.
 *
 * It carries no identifier of the shopper. It names only the collaborators
 * who were linked to the shopper and no longer are, so their activity can
 * say so.
 */
final class CustomerDataErased implements Event
{
    /**
     * @param list<int> $unlinkedCollaboratorIds
     * @param int $opportunityCount How many opportunities were retired.
     */
    public function __construct(
        private readonly array $unlinkedCollaboratorIds,
        private readonly int $opportunityCount
    ) {
    }

    /**
     * @return list<int>
     */
    public function getUnlinkedCollaboratorIds(): array
    {
        return $this->unlinkedCollaboratorIds;
    }

    public function getOpportunityCount(): int
    {
        return $this->opportunityCount;
    }

    public static function getId(): string
    {
        return 'customer_data_erased';
    }
}
