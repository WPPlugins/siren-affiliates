<?php

namespace Siren\Products\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreRecord;

/**
 * Siren's own record of a product.
 *
 * It holds only what Siren needs to index the product: the name people know
 * it by, and where it went if a merchant merged it. Which stores sell it, and
 * their ids and names for it, live on its {@see ProductIdentity} rows, and it
 * may have none. Its owners are {@see ProductOwner} rows. Prices and stock
 * stay in the stores.
 *
 * Two products may share a name. Each store's listing is its own product
 * until a merchant merges them.
 */
final class Product implements DataModel, HasSingleIntIdentity, StoreRecord
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    /** The longest name Siren keeps. Longer store names are cut to fit. */
    public const NAME_LENGTH = 255;

    /**
     * @param string $name The name people know it by. It's taken from the first store that reports it, and the merchant may change it.
     * @param int|null $mergedIntoId The product this one was merged into, or null for a live product.
     */
    public function __construct(
        int $id,
        protected string $name,
        protected ?int $mergedIntoId,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->modifiedDate = $modifiedDate ?? clone $this->createdDate;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getMergedIntoId(): ?int
    {
        return $this->mergedIntoId;
    }

    public function isMerged(): bool
    {
        return $this->mergedIntoId !== null;
    }
}
