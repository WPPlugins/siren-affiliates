<?php

namespace Siren\Inbound\Service;

use Siren\Extensions\Core\Enums\Features;
use Siren\Extensions\Core\Interfaces\Extension;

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
 * @see \Siren\Essentials\Core\Conversions\Handlers\RegisterEssentialsConversionTypes
 * @see \Siren\Inbound\Service\Sources\GenericCommerceSource::mapRenewal()
 */
final class CloudCommerceExtension implements Extension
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
}
