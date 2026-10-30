<?php

namespace Siren\Coupons\Core\Interfaces;

/**
 * Whether the caller may read store credit codes on the coupon routes.
 *
 * A store credit code spends a collaborator's credit at checkout, so it is
 * worth money to whoever reads it. Siren Cloud lets a caller read one only
 * with the permission to read store credit, which an API key never holds. A
 * WordPress install has no API keys, and its coupon routes already ask for an
 * admin, so it lets every caller read them.
 */
interface StoreCreditCodeAccess
{
    public function canRead(): bool;
}
