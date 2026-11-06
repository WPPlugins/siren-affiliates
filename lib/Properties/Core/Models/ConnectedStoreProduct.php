<?php

namespace Siren\Properties\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A product in a connected property's catalog, as the property last told Siren
 * Cloud about it.
 *
 * The property sends a short summary of each product: its id, name, SKU, type,
 * status and the address of its edit screen. Cloud keeps one row per property
 * and product, so the Product owners screen can list the property's products and
 * search them without asking the property. The row says nothing about who owns
 * the product. Ownership stays in the product's mapping, which the property's
 * own product panel reads and writes.
 *
 * SaaS-only, like {@see Property}.
 */
final class ConnectedStoreProduct implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected DateTime $syncedAt;

    /** The longest product id a property may send, as for any outside record. */
    public const EXTERNAL_ID_MAX_LENGTH = 32;
    public const NAME_MAX_LENGTH = 255;
    public const SKU_MAX_LENGTH = 100;
    public const TYPE_MAX_LENGTH = 40;
    public const STATUS_MAX_LENGTH = 20;
    public const EDIT_URL_MAX_LENGTH = 500;

    public function __construct(
        int $id,
        protected int $propertyId,
        protected string $platform,
        protected string $externalId,
        protected string $name,
        protected ?string $sku = null,
        protected ?string $productType = null,
        protected ?string $status = null,
        protected ?string $editUrl = null,
        ?DateTime $syncedAt = null,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null,
        protected ?string $parentExternalId = null,
    ) {
        $this->id = $id;
        $this->syncedAt = $syncedAt ?? new DateTime();
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
    }

    /** The property, the Property it stands for. */
    public function getPropertyId(): int
    {
        return $this->propertyId;
    }

    /** The platform's short name, such as `wc`. */
    public function getPlatform(): string
    {
        return $this->platform;
    }

    /** The property's id for the product. */
    public function getExternalId(): string
    {
        return $this->externalId;
    }

    /** The parent product's platform id when this row is a variation. */
    public function getParentExternalId(): ?string
    {
        return $this->parentExternalId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSku(): ?string
    {
        return $this->sku;
    }

    /** The property's product type, such as `simple` or `variable`. */
    public function getProductType(): ?string
    {
        return $this->productType;
    }

    /** The property's status for the product, such as `publish`, `draft` or `trash`. */
    public function getStatus(): ?string
    {
        return $this->status;
    }

    /** The address of the product's edit screen in the property. */
    public function getEditUrl(): ?string
    {
        return $this->editUrl;
    }

    /** When the property last sent this product, by Cloud's clock. */
    public function getSyncedAt(): DateTime
    {
        return $this->syncedAt;
    }
}
