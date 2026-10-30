<?php

namespace Siren\Products\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A sale line's link to the Siren product it sold, and the store listing it
 * sold through.
 *
 * The product and the listing can move apart: a merge moves the listing to
 * another product, and "Split off" moves it back. So the link holds both.
 * A bundle line links several products, one row each. A line sold in Siren
 * itself would have a product and no listing.
 *
 * The owner stamp stays on the line as an attribute, because it records who
 * owned the product when it sold, which commissions keep reading.
 */
final class TransactionDetailProduct implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    /**
     * @param int $transactionDetailId The sale line.
     * @param int $productId The Siren product.
     * @param int|null $productIdentityId The store listing it sold through, or null when there is none.
     */
    public function __construct(
        int $id,
        protected int $transactionDetailId,
        protected int $productId,
        protected ?int $productIdentityId,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getTransactionDetailId(): int
    {
        return $this->transactionDetailId;
    }

    public function getProductId(): int
    {
        return $this->productId;
    }

    public function getProductIdentityId(): ?int
    {
        return $this->productIdentityId;
    }
}
