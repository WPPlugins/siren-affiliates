<?php

namespace Siren\Products\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\StoreRecords\Core\Models\MergeResult;

/**
 * A merchant merged Siren products into one. The survivor now holds every
 * store listing and sale link of the merged products, which point to it
 * through `mergedIntoId`.
 *
 * When the products had different owners, the merchant chose whether
 * everyone owns the survivor or it keeps its own. The event names who that
 * linked to the survivor and who it unlinked.
 */
final class ProductsMerged implements Event
{
    /**
     * @param list<int> $linkedOwnerIds Collaborators who now own the survivor and didn't before.
     * @param list<int> $unlinkedOwnerIds Collaborators who owned a merged product and don't own the survivor.
     */
    public function __construct(
        protected readonly MergeResult $result,
        public readonly array $linkedOwnerIds = [],
        public readonly array $unlinkedOwnerIds = []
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

    public static function getId(): string
    {
        return 'products_merged';
    }
}
