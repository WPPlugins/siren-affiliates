<?php

namespace Siren\Coupons\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Links an open coupon use, one made at the cart that no sale took yet, to a
 * sale, only while no other sale has taken it.
 */
interface OpenCouponUseClaim
{
    /**
     * @return bool Whether this call linked it. False when another sale took it first.
     * @throws DatastoreErrorException
     */
    public function claim(int $useId, int $transactionId): bool;
}
