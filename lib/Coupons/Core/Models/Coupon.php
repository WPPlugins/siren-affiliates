<?php

namespace Siren\Coupons\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreRecord;

/**
 * Siren's own record of a coupon.
 *
 * It holds only what Siren needs to index the coupon: the code people know
 * it by, the collaborator it credits, and where it went if it was merged.
 * Which stores have it, and their ids for it, live on its
 * {@see CouponIdentity} rows, and it may have none. Prices, amounts, limits
 * and expiry stay in the stores.
 *
 * Two coupons may share a code. Each store's "SAVE20" is its own coupon until
 * a merchant merges them.
 */
final class Coupon implements StoreRecord
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    /**
     * The longest code. It matches the collaborator aliases table, so every
     * code held today fits.
     */
    public const CODE_LENGTH = 255;

    /** The longest currency code, as store credit keeps it. */
    public const CURRENCY_LENGTH = 50;

    /**
     * @param string $code The code as shoppers type it. It's taken from the first store copy, and the merchant may change it.
     * @param int|null $holderId The collaborator this coupon credits, or null.
     * @param int|null $mergedIntoId The coupon this one was merged into, or null. A merged coupon never matches.
     * @param string|null $currency Set only on a store credit coupon, to its currency.
     */
    public function __construct(
        int $id,
        protected string $code,
        protected ?int $holderId,
        protected ?int $mergedIntoId,
        protected ?string $currency,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->modifiedDate = $modifiedDate ?? clone $this->createdDate;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getHolderId(): ?int
    {
        return $this->holderId;
    }

    public function getMergedIntoId(): ?int
    {
        return $this->mergedIntoId;
    }

    public function isMerged(): bool
    {
        return $this->mergedIntoId !== null;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    /**
     * Whether this is a store credit coupon, which Siren makes for a
     * collaborator's credit rather than for attribution.
     */
    public function isStoreCredit(): bool
    {
        return $this->currency !== null;
    }
}
