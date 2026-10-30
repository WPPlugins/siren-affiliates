<?php

namespace Siren\Coupons\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Traits\WithStoreIdentity;

/**
 * One store's copy of a Siren coupon: the coupon at one Property, in one
 * integration, under the store's own id.
 *
 * It carries the columns every identity shares (see
 * {@see \Siren\StoreRecords\Core\Support\StoreIdentityFields}), and the two a
 * coupon is matched by: the code at this store, and the value a sale names
 * the coupon by when that differs, such as a Stripe `promo_` id.
 */
final class CouponIdentity implements StoreIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithStoreIdentity;

    /** The columns a coupon identity is matched by. */
    public const MATCH_COLUMNS = ['code', 'bindingCode'];

    /**
     * @param int $couponId The Siren coupon.
     * @param string $code The code at this store. Empty when Siren knows only the binding code so far.
     * @param string $bindingCode The value a sale names the coupon by, when it differs from the code. Empty otherwise.
     * @param int $propertyId The Property, or 0 on a standalone install or for every Property.
     * @param string $integration The integration's own id, or empty for every integration.
     * @param string|null $platformId The store's id for its coupon, or null until Siren learns it.
     * @param bool $deleted Whether the store deleted or trashed its coupon.
     * @param DateTime|null $modifiedDate When the store last changed its coupon.
     */
    public function __construct(
        int $id,
        protected int $couponId,
        protected string $code,
        protected string $bindingCode,
        int $propertyId,
        string $integration,
        ?string $platformId,
        bool $deleted,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    ) {
        $this->id = $id;
        $this->propertyId = $propertyId;
        $this->integration = $integration;
        $this->platformId = $platformId;
        $this->deleted = $deleted;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->modifiedDate = $modifiedDate ?? clone $this->createdDate;
    }

    public function getCouponId(): int
    {
        return $this->couponId;
    }

    public function getRecordId(): int
    {
        return $this->couponId;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getBindingCode(): string
    {
        return $this->bindingCode;
    }

    /** @inheritDoc */
    public function getMatchValues(): array
    {
        return array_filter(
            ['code' => $this->code, 'bindingCode' => $this->bindingCode],
            fn (string $value) => $value !== ''
        );
    }
}
