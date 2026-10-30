<?php

namespace Siren\Coupons\Service\Services;

use Siren\Coupons\Core\Interfaces\StoreCreditCodeAccess;

/**
 * Every caller the coupon routes let in may read store credit codes, as on a
 * WordPress install, where those routes already ask for an admin.
 */
class AnyCallerReadsStoreCreditCodes implements StoreCreditCodeAccess
{
    public function canRead(): bool
    {
        return true;
    }
}
