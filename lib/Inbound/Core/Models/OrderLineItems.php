<?php

namespace Siren\Inbound\Core\Models;

/**
 * Where an order's product lines sit in a webhook payload.
 *
 * Pure data, read relative to each entry of the list at {@see self::getListPath()}.
 * Each entry becomes a product line on the transaction, carrying the
 * platform's product id, variant id, line id, and SKU as line attributes, so
 * a later feature can match a line to the collaborator who owns the product.
 *
 * Amounts follow the order's amount format. The amount is the line before
 * order discounts, either per unit (Shopify `price`) or for the whole line
 * (Stripe `amount_subtotal`). Without a quantity path each line counts as one
 * unit at its line amount, for platforms whose line quantity is not a count
 * of products, such as metered usage on a Stripe invoice.
 *
 * Tax inside a line price is taken out in one of two ways:
 *
 * - {@see self::getIncludedTax()} is the line's tax, taken out only when the
 *   order says its prices include tax (Shopify `taxes_included`).
 * - {@see self::getInclusiveTax()} is tax the payload marks as inclusive on
 *   the line itself, always taken out (Stripe invoice line taxes whose
 *   `tax_behavior` is `inclusive`).
 *
 * @see \Siren\Inbound\Core\Models\OrderBreakdown
 * @see \Siren\Inbound\Service\Services\OrderLinesBuilder
 */
final class OrderLineItems
{
    private string $listPath;
    private string $amountPath;
    private bool $amountIsUnitPrice;
    private ?string $quantityPath;

    /** @var string[] */
    private array $productIdPaths;

    /** @var string[] */
    private array $variantIdPaths;

    private ?string $lineIdPath;

    /** @var string[] */
    private array $namePaths;

    private ?string $skuPath;

    /** @var PayloadAmount[] */
    private array $includedTax;

    /** @var PayloadAmount[] */
    private array $inclusiveTax;

    /**
     * @param string $listPath The list of line items, such as `line_items`.
     * @param string $amountPath The line amount before order discounts.
     * @param bool $amountIsUnitPrice Whether the amount is per unit rather than for the whole line.
     * @param string|null $quantityPath The line quantity, or null to count each line as one unit.
     * @param string[] $productIdPaths Candidate paths to the platform's product id.
     * @param string[] $variantIdPaths Candidate paths to the platform's variant or price id.
     * @param string|null $lineIdPath The platform's id for the line itself, which a refund names.
     * @param string[] $namePaths Candidate paths to the line's name.
     * @param string|null $skuPath The line's SKU.
     * @param PayloadAmount[] $includedTax The line's tax, taken out when the order's prices include tax.
     * @param PayloadAmount[] $inclusiveTax Tax marked inclusive on the line, always taken out.
     */
    public function __construct(
        string  $listPath,
        string  $amountPath,
        bool    $amountIsUnitPrice,
        ?string $quantityPath,
        array   $productIdPaths = [],
        array   $variantIdPaths = [],
        ?string $lineIdPath = null,
        array   $namePaths = [],
        ?string $skuPath = null,
        array   $includedTax = [],
        array   $inclusiveTax = []
    ) {
        $this->listPath = $listPath;
        $this->amountPath = $amountPath;
        $this->amountIsUnitPrice = $amountIsUnitPrice;
        $this->quantityPath = $quantityPath;
        $this->productIdPaths = $productIdPaths;
        $this->variantIdPaths = $variantIdPaths;
        $this->lineIdPath = $lineIdPath;
        $this->namePaths = $namePaths;
        $this->skuPath = $skuPath;
        $this->includedTax = $includedTax;
        $this->inclusiveTax = $inclusiveTax;
    }

    public function getListPath(): string
    {
        return $this->listPath;
    }

    public function getAmountPath(): string
    {
        return $this->amountPath;
    }

    public function isAmountUnitPrice(): bool
    {
        return $this->amountIsUnitPrice;
    }

    public function getQuantityPath(): ?string
    {
        return $this->quantityPath;
    }

    /**
     * @return string[]
     */
    public function getProductIdPaths(): array
    {
        return $this->productIdPaths;
    }

    /**
     * @return string[]
     */
    public function getVariantIdPaths(): array
    {
        return $this->variantIdPaths;
    }

    public function getLineIdPath(): ?string
    {
        return $this->lineIdPath;
    }

    /**
     * @return string[]
     */
    public function getNamePaths(): array
    {
        return $this->namePaths;
    }

    public function getSkuPath(): ?string
    {
        return $this->skuPath;
    }

    /**
     * @return PayloadAmount[]
     */
    public function getIncludedTax(): array
    {
        return $this->includedTax;
    }

    /**
     * @return PayloadAmount[]
     */
    public function getInclusiveTax(): array
    {
        return $this->inclusiveTax;
    }
}
