<?php

namespace Siren\Transactions\Core\Interfaces;

/**
 * Implemented by integrations that produce transaction sources.
 *
 * Allows each transaction-producing integration to declare its own source
 * identifiers rather than requiring a central mapping in the Transactions layer.
 *
 * @see \Siren\Transactions\Service\Listeners\RegisterTransactionSources
 */
interface HasTransactionSources
{
    /**
     * Returns the transaction sources this integration provides.
     *
     * Keyed by source type identifier (e.g., 'wc_order'), valued by display name (e.g., 'WooCommerce').
     *
     * @return array<string, string> Map of source_id => display_name
     */
    public function getTransactionSources(): array;
}
