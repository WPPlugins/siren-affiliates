<?php

namespace Siren\Commerce\Models;

/**
 * One line of an order that a refund gives back, as the platform names it.
 *
 * The line is found among the sale's recorded lines by the first reference
 * that matches: Siren's own line id, then the platform's line id (stored on
 * the sale line as its `lineId` attribute), then the product's SKU.
 *
 * @see RefundDetails
 * @see \Siren\Transactions\Engine\Core\Services\RefundLineRecorder
 */
final class RefundedLine
{
    /**
     * @param string|null $lineId The platform's id for the order line, such as a Shopify line item id or a WooCommerce order item id.
     * @param int $quantity How many units the refund gives back. Zero when the refund returns money but no units.
     * @param int|null $amount The money refunded for this line, in minor units, when the platform says. Null means the line's own unit price times the quantity.
     * @param int|null $detailId Siren's id for the recorded sale line, when the caller knows it.
     * @param string|null $sku The product's SKU, used when no line id matches, as for a sale recorded before Siren kept line ids.
     */
    public function __construct(
        private readonly ?string $lineId,
        private readonly int $quantity,
        private readonly ?int $amount = null,
        private readonly ?int $detailId = null,
        private readonly ?string $sku = null
    ) {
    }

    public function getLineId(): ?string
    {
        return $this->lineId;
    }

    public function getQuantity(): int
    {
        return max(0, $this->quantity);
    }

    public function getAmount(): ?int
    {
        return $this->amount === null ? null : max(0, $this->amount);
    }

    public function getDetailId(): ?int
    {
        return $this->detailId;
    }

    public function getSku(): ?string
    {
        return $this->sku;
    }

    /**
     * @return array{lineId: ?string, quantity: int, amount: ?int, detailId: ?int, sku: ?string}
     */
    public function toArray(): array
    {
        return [
            'lineId' => $this->lineId,
            'quantity' => $this->getQuantity(),
            'amount' => $this->getAmount(),
            'detailId' => $this->detailId,
            'sku' => $this->sku,
        ];
    }

    /**
     * @param array<string, mixed> $data As {@see self::toArray()} writes it.
     */
    public static function fromArray(array $data): self
    {
        $lineId = $data['lineId'] ?? null;
        $sku = $data['sku'] ?? null;

        return new self(
            is_scalar($lineId) && (string) $lineId !== '' ? (string) $lineId : null,
            is_numeric($data['quantity'] ?? null) ? (int) $data['quantity'] : 0,
            is_numeric($data['amount'] ?? null) ? (int) $data['amount'] : null,
            is_numeric($data['detailId'] ?? null) ? (int) $data['detailId'] : null,
            is_scalar($sku) && (string) $sku !== '' ? (string) $sku : null
        );
    }
}
