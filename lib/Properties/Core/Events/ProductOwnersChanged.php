<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * The collaborators who own one product changed.
 *
 * `propertyId` is the Property the product's source belongs to, or null for a
 * source no Property holds. `productName` is null when Siren never saw one.
 *
 * @see \Siren\Inbound\Service\Rest\SetProductOwners
 */
final class ProductOwnersChanged implements Event
{
    /**
     * @param list<int> $addedCollaboratorIds
     * @param list<int> $removedCollaboratorIds
     */
    public function __construct(
        public readonly string $source,
        public readonly string $productId,
        public readonly ?string $productName,
        public readonly ?int $propertyId,
        public readonly array $addedCollaboratorIds,
        public readonly array $removedCollaboratorIds,
    ) {
    }

    public static function getId(): string
    {
        return 'product_owners_changed';
    }
}
