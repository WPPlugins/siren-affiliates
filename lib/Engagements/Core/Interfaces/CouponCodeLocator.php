<?php

namespace Siren\Engagements\Core\Interfaces;

use Siren\Collaborators\Core\Interfaces\CollaboratorLocator;

/**
 * Finds the collaborator a coupon code credits at the current store.
 *
 * Builds without coupon records answer from the coupon aliases
 * ({@see \Siren\Engagements\Core\Locators\CollaboratorFromAlias}). Where
 * Siren keeps its own coupon records, they answer
 * ({@see \Siren\Coupons\Core\Locators\CollaboratorFromCouponRecord}).
 */
interface CouponCodeLocator extends CollaboratorLocator
{
    /**
     * @param string $alias The coupon code.
     * @param string|null $source The integration the coupon use came from, such as `wc` or `shopify`, or null when unknown.
     */
    public function setAlias(string $alias, ?string $source = null): static;
}
