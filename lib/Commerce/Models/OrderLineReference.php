<?php

namespace Siren\Commerce\Models;

/**
 * What a platform says about one line of an order, enough to find the sale
 * line Siren recorded for it: the platform's own id for the line, its kind,
 * its name, and for a product its SKU and product id.
 *
 * Sale lines recorded before Siren kept the platform's line id are given it
 * from these, so a later refund that names the line finds it.
 *
 * @see OrderRefundHistory
 */
final class OrderLineReference
{
    public const PRODUCT = 'product';
    public const SHIPPING = 'shipping';
    public const FEE = 'fee';

    /**
     * @param string $lineId The platform's id for the order line.
     * @param string $kind One of {@see self::PRODUCT}, {@see self::SHIPPING} or {@see self::FEE}.
     */
    public function __construct(
        private readonly string $lineId,
        private readonly string $kind,
        private readonly string $name = '',
        private readonly ?string $sku = null,
        private readonly ?string $productId = null
    ) {
    }

    public function getLineId(): string
    {
        return $this->lineId;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSku(): ?string
    {
        return $this->sku === null || trim($this->sku) === '' ? null : trim($this->sku);
    }

    public function getProductId(): ?string
    {
        return $this->productId === null || trim($this->productId) === '' ? null : trim($this->productId);
    }
}
