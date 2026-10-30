<?php

namespace Siren\Coupons\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\StoreRecords\Core\Models\SplitResult;

/**
 * A merchant split one store's copy of a coupon off into a Siren coupon of
 * its own, with the uses that came through it and no collaborator linked.
 */
final class CouponIdentitySplit implements Event
{
    public function __construct(protected readonly SplitResult $result)
    {
    }

    public function getResult(): SplitResult
    {
        return $this->result;
    }

    public static function getId(): string
    {
        return 'coupon_identity_split';
    }
}
