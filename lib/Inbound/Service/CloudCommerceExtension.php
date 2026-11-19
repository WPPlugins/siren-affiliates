<?php

namespace Siren\Inbound\Service;

use Siren\Extensions\Core\Enums\Features;
use Siren\Extensions\Core\Interfaces\Extension;
use Siren\Inbound\Service\Definitions\ShopifySourceDefinition;
use Siren\Inbound\Service\Definitions\StripeSourceDefinition;
use Siren\Transactions\Core\Interfaces\HasTransactionSources;

/**
 * Siren Cloud's own commerce sources, declared as an extension.
 *
 * On WordPress each commerce plugin's integration declares the features it
 * supports, and the program editor offers a conversion type only when an
 * active extension supports it. WooCommerce declares renewals when
 * WooCommerce Subscriptions is active. Siren Cloud's Stripe source renews
 * the sale that started a subscription on every `invoice.paid` for a
 * subscription cycle, so Cloud declares renewals here and programs can opt in
 * to paying on them.
 *
 *
 * It also names its sources' orders, the way each WordPress integration does,
 * so a Stripe order reads "Stripe" in the transaction lists and not its
 * mapping type, `stripe_order`.
 *
 * @see \Siren\Essentials\Core\Conversions\Handlers\RegisterEssentialsConversionTypes
 * @see \Siren\Inbound\Service\Sources\GenericCommerceSource::mapRenewal()
 * @see \Siren\Transactions\Service\Listeners\RegisterTransactionSources
 */
final class CloudCommerceExtension implements Extension, HasTransactionSources
{
    public static function getId(): string
    {
        return 'siren-cloud-commerce';
    }

    public function getName(): string
    {
        return 'Siren Cloud commerce';
    }

    public function getDescription(): string
    {
        return 'Sales, subscription renewals, and refunds from Stripe, Shopify, and other connected platforms.';
    }

    public function canActivate(): bool
    {
        return true;
    }

    public function getIsActive(): bool
    {
        return true;
    }

    /**
     * @return string[] The features Cloud's commerce sources support.
     */
    public function getSupports(): array
    {
        return [Features::Renewals];
    }

    public function getRootPath(): string
    {
        return __DIR__;
    }

    /**
     * The order types Cloud's transactions can carry, by the name a person
     * reads, without the Property a connected store's types are kept under.
     *
     * The WordPress ones arrive from connected stores and stores moved to
     * Cloud, under the types each plugin's integration writes on the site.
     * The rest are Cloud's own sources: the source's slug with `_order`, as
     * {@see \Siren\Inbound\Service\Services\InboundBindingTypes::order()}
     * writes them.
     *
     * @return array<string, string>
     */
    public function getTransactionSources(): array
    {
        return [
            'wc_order' => 'WooCommerce',
            'edd_order' => 'Easy Digital Downloads',
            'llms_order' => 'LifterLMS',
            // A LifterLMS renewal is recorded against the recurring payment.
            'llms_transaction' => 'LifterLMS',
            'nc_order' => 'North Commerce',
            'ld_transaction' => 'LearnDash',
            StripeSourceDefinition::SLUG . '_order' => 'Stripe',
            // A Stripe test-mode purchase, recorded as a test sale.
            \Siren\Transactions\Core\Services\TestSaleContext::testIntegration(StripeSourceDefinition::SLUG) . '_order' => 'Stripe test mode',
            ShopifySourceDefinition::SLUG . '_order' => 'Shopify',
            // A Medusa store's order, sent by its plugin.
            'medusa_order' => 'Medusa',
            // A sale an admin sent from Siren to try it out.
            \Siren\Inbound\Service\Services\TestSaleService::BINDING_TYPE => 'Test sale',
        ];
    }
}
