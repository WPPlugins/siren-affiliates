<?php

namespace Siren\Engagements\Core\Models;

/**
 * One integration the event catalog names.
 */
final class TriggerIntegration
{
    /**
     * @param string $id The id the integration reports, such as `wc`, which matches {@see \Siren\StoreRecords\Core\Models\ReportedIntegration::$id}.
     * @param string $name Its name, such as `WooCommerce`.
     * @param bool $onWordPress Whether it runs inside a WordPress edition. Stripe and Shopify connect to Siren Cloud only.
     * @param string|null $directorySlug Its card in Siren Cloud's Integrations directory.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly bool $onWordPress,
        public readonly ?string $directorySlug
    ) {
    }
}
