<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Models\Opportunity;

class CouponApplied implements Event
{
    protected string $code;
    protected Opportunity $opportunity;

    public function __construct(string $code, Opportunity $opportunity)
    {
        $this->opportunity = $opportunity;
        $this->code = $code;
    }

    /**
     * Returns the coupon code that was applied.
     *
     * @return string The coupon code identifier.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    public function getOpportunity(): Opportunity
    {
        return $this->opportunity;
    }

    public static function getId(): string
    {
        return 'coupon_used';
    }
}