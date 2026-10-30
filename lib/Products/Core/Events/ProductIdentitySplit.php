<?php

namespace Siren\Products\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\StoreRecords\Core\Models\SplitResult;

/**
 * A merchant split one store's listing off a Siren product into a product of
 * its own. The new product took the sale lines sold through that listing and
 * a copy of the owners, named here, so nobody stopped earning.
 */
final class ProductIdentitySplit implements Event
{
    /**
     * @param list<int> $ownerIds The owners the new product was given.
     */
    public function __construct(
        protected readonly SplitResult $result,
        public readonly array $ownerIds = []
    ) {
    }

    public function getResult(): SplitResult
    {
        return $this->result;
    }

    public static function getId(): string
    {
        return 'product_identity_split';
    }
}
