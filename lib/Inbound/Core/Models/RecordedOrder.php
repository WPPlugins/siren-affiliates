<?php

namespace Siren\Inbound\Core\Models;

/**
 * What Siren recorded for one order, as far as refund coverage needs it.
 *
 * Built from the order's transaction lines, or from the lines kept on a held
 * order. The total is every line's value times its quantity, which is what
 * the customer paid, since inbound lines always add up to the order total.
 * The merchandise is the item and discount lines alone, the part a program
 * counts by default.
 *
 * The line quantities are the product lines' quantities by the platform's
 * line id. A product line with no line id is counted in
 * {@see self::getUnidentifiedProductLines()}, and its presence means an
 * item-by-item comparison cannot prove a refund covers the whole order.
 *
 * @see \Siren\Inbound\Service\Services\RefundCoverageResolver
 */
final class RecordedOrder
{
    /** The line attribute that carries the platform's line id. */
    public const LINE_ID_ATTRIBUTE = 'lineId';

    /** Line types that are items a refund returns. */
    public const ITEM_TYPES = ['product', 'subscription'];

    private int $total;

    private int $merchandise;

    /** @var array<string, int> */
    private array $lineQuantities;

    private int $unidentifiedProductLines;

    /**
     * @param int $total Every line's value times its quantity, in minor units.
     * @param array<string, int> $lineQuantities Product line quantities by platform line id.
     * @param int $unidentifiedProductLines Product lines that carry no platform line id.
     * @param int $merchandise The item and discount lines' value times quantity, in minor units.
     */
    public function __construct(int $total, array $lineQuantities, int $unidentifiedProductLines, int $merchandise)
    {
        $this->total = $total;
        $this->merchandise = $merchandise;
        $this->lineQuantities = $lineQuantities;
        $this->unidentifiedProductLines = $unidentifiedProductLines;
    }

    /**
     * Builds the record from transaction detail arrays, the shape a sale is recorded in.
     *
     * @param array<int, array<string, mixed>> $lines The lines.
     * @return self
     */
    public static function fromLines(array $lines): self
    {
        $total = 0;
        $merchandise = 0;
        $quantities = [];
        $unidentified = 0;

        foreach ($lines as $line) {
            $value = (int) ($line['value'] ?? 0);
            $quantity = (int) ($line['quantity'] ?? 1);
            $total += $value * $quantity;

            if (($line['type'] ?? '') === 'discount') {
                $merchandise += $value * $quantity;
            }

            if (!in_array($line['type'] ?? '', self::ITEM_TYPES, true)) {
                continue;
            }

            $merchandise += $value * $quantity;

            $lineId = $line['attributes'][self::LINE_ID_ATTRIBUTE] ?? null;

            if (!is_string($lineId) || $lineId === '') {
                $unidentified++;

                continue;
            }

            $quantities[$lineId] = ($quantities[$lineId] ?? 0) + $quantity;
        }

        return new self($total, $quantities, $unidentified, $merchandise);
    }

    public function getTotal(): int
    {
        return $this->total;
    }

    public function getMerchandise(): int
    {
        return $this->merchandise;
    }

    /**
     * @return array<string, int>
     */
    public function getLineQuantities(): array
    {
        return $this->lineQuantities;
    }

    public function getUnidentifiedProductLines(): int
    {
        return $this->unidentifiedProductLines;
    }
}
