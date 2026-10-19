<?php

namespace Siren\Configs\Core\Interfaces;

/**
 * The currency the platform itself sells in, such as WooCommerce's store
 * currency, for when Siren's own default currency setting cannot be read.
 */
interface PlatformDefaultCurrency
{
    /**
     * The currency code, or null when the platform has none.
     */
    public function getCurrencyCode(): ?string;
}
