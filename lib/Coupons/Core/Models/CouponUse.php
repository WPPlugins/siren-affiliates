<?php

namespace Siren\Coupons\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * One use of a coupon: the Siren coupon, the store copy the store named, the
 * shopper's opportunity, and the sale once Siren records it.
 *
 * The code is matched to a Siren id once, where the store hands it over, and
 * everything after works on these ids. A merge moves uses to the surviving
 * coupon, and a split takes the uses that came through the identity it
 * splits off.
 */
final class CouponUse implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    /**
     * @param int $couponId The Siren coupon.
     * @param int $couponIdentityId The store copy the store named.
     * @param int|null $opportunityId The shopper's opportunity, when there is one.
     * @param int|null $transactionId The sale, once it is recorded.
     */
    public function __construct(
        int $id,
        protected int $couponId,
        protected int $couponIdentityId,
        protected ?int $opportunityId,
        protected ?int $transactionId,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getCouponId(): int
    {
        return $this->couponId;
    }

    public function getCouponIdentityId(): int
    {
        return $this->couponIdentityId;
    }

    public function getOpportunityId(): ?int
    {
        return $this->opportunityId;
    }

    public function getTransactionId(): ?int
    {
        return $this->transactionId;
    }
}
