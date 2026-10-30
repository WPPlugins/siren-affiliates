<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * A shopper used a coupon code.
 *
 * The source is the integration the coupon belongs to, such as `wc`, `edd`,
 * `llms`, `nc`, `shopify` or `stripe`, so the code is looked up among that
 * integration's codes first
 * ({@see \Siren\Engagements\Core\Services\CouponAliasType}). Null when the
 * sender did not say.
 */
class CouponApplied implements Event
{
    protected string $code;
    protected Opportunity $opportunity;
    protected readonly ?string $source;

    public function __construct(string $code, Opportunity $opportunity, ?string $source = null)
    {
        $this->opportunity = $opportunity;
        $this->code = $code;
        $this->source = $source;
    }

    /**
     * The integration the coupon belongs to, or null when unknown.
     */
    public function getSource(): ?string
    {
        return $this->source;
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