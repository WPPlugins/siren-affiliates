<?php

namespace Siren\Products\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Someone changed who earns from a Siren product: collaborators linked or
 * unlinked on the product page or its owner routes. The owners belong to the
 * product, so the change reaches every store that sells it.
 */
final class ProductOwnersReplaced implements Event
{
    /**
     * @param list<int> $addedCollaboratorIds
     * @param list<int> $removedCollaboratorIds
     */
    public function __construct(
        public readonly int $productId,
        public readonly array $addedCollaboratorIds,
        public readonly array $removedCollaboratorIds
    ) {
    }

    public static function getId(): string
    {
        return 'product_owners_replaced';
    }
}
