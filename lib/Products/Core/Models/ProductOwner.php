<?php

namespace Siren\Products\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A collaborator who earns from a Siren product.
 *
 * Owners link to the Siren product, never to one store's listing, so linking
 * an owner once covers every store that sells it. A listing a store removes
 * keeps the product's owners.
 */
final class ProductOwner implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    /**
     * The most owners one product may have. The owner stamp Siren writes on a
     * sale line must fit its attribute column, as
     * {@see \Siren\Mappings\Core\Services\ProductOwnerService::MAX_OWNERS} holds today.
     */
    public const MAX_PER_PRODUCT = 10;

    /**
     * @param int $productId The Siren product.
     * @param int $collaboratorId The collaborator who earns from it.
     */
    public function __construct(
        int $id,
        protected int $productId,
        protected int $collaboratorId,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getProductId(): int
    {
        return $this->productId;
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }
}
