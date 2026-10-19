<?php

namespace Siren\Inbound\Service\Services;

use Siren\Inbound\Core\Interfaces\CommerceMappingService;
use Siren\Inbound\Core\Models\OrderBreakdown;
use Siren\Inbound\Core\Models\OrderLineItems;
use Siren\Inbound\Core\Models\PayloadAmount;
use Siren\Inbound\Core\Models\RecordedOrder;
use Siren\Inbound\Core\Support\JsonPathReader;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Validations\Core\Limits;

/**
 * Splits a paid order's payload into typed transaction lines.
 *
 * The lines match what the WooCommerce integration writes on WordPress:
 *
 * - Product lines at their price before order discounts, one per payload
 *   line item when the payload carries them, otherwise one line for the
 *   merchandise. Each item line keeps the platform's product id, variant id,
 *   line id, and SKU as attributes.
 * - One `discount` line, negative, for the order discount.
 * - One `shipping` line and one `tax` line.
 * - One `fee` line, "Other charges", for anything else the customer paid,
 *   such as tips and duties.
 *
 * Programs count product and discount lines by default, so a 10% program on
 * a $100 order with $10 shipping and $8 tax pays $10.00, as on WordPress.
 *
 * The lines always add up to the order total. Item lines that come to less
 * than the merchandise are topped up with an "Other items" product line,
 * which covers payloads that list only some of their lines. A shortfall
 * against the total is added to the discount line, so an amount the payload
 * does not explain can only lower the commission base, never raise it.
 *
 * Returns null when the merchandise cannot be read, so the caller can fall
 * back to a single line for the order total.
 *
 * @see \Siren\Inbound\Core\Models\OrderBreakdown
 * @see \Siren\WordPress\Extensions\WooCommerce\Adapters\OrderToTransactionDetailsAdapter
 */
class OrderLinesBuilder
{
    /** Lines kept free for the discount, shipping, tax, other items, and other charges lines. */
    private const RESERVED_LINES = 5;

    protected JsonPathReader $reader;
    protected PayloadAmountReader $amounts;
    protected CommerceMappingService $commerce;

    public function __construct(JsonPathReader $reader, PayloadAmountReader $amounts, CommerceMappingService $commerce)
    {
        $this->reader = $reader;
        $this->amounts = $amounts;
        $this->commerce = $commerce;
    }

    /**
     * Builds the order's lines.
     *
     * @param OrderBreakdown $breakdown Where the order's parts sit.
     * @param array<string, mixed> $data The payload root.
     * @param int $total The order total the mapping read, in minor units.
     * @param string $format One of the OutcomeMapping::AMOUNT_* constants.
     * @param string $currency The order currency.
     * @param string[] $zeroDecimalCurrencies Zero-decimal currency codes.
     * @return array<int, array<string, mixed>>|null The lines, or null when the merchandise cannot be read.
     */
    public function build(
        OrderBreakdown $breakdown,
        array          $data,
        int            $total,
        string         $format,
        string         $currency,
        array          $zeroDecimalCurrencies
    ): ?array {
        $read = fn(array $candidates): ?int => $candidates === []
            ? null
            : $this->amounts->first($data, $candidates, $format, $currency, $zeroDecimalCurrencies);

        $merchandise = $read($breakdown->getMerchandise());

        if ($merchandise === null) {
            return null;
        }

        $total = $read($breakdown->getTotal()) ?? $total;
        $discount = $read($breakdown->getDiscount());
        $discount = $discount === null ? null : abs($discount);
        $shipping = max(0, $read($breakdown->getShipping()) ?? 0);
        $tax = max(0, $read($breakdown->getTax()) ?? 0);

        $includedPath = $breakdown->getTaxesIncludedPath();
        $included = $includedPath !== null && $this->reader->get($data, $includedPath) === true;

        $items = $this->readItems($breakdown->getLineItems(), $data, $included, $format, $currency, $zeroDecimalCurrencies);

        if ($included) {
            // Prices and shipping include the tax. Take it out of both, so the
            // tax line is the only place it is counted.
            $shippingTax = min($shipping, max(0, $read($breakdown->getShippingTax()) ?? 0));
            $merchandise -= max(0, $tax - $shippingTax);
            $shipping -= $shippingTax;
        }

        $afterDiscounts = $breakdown->isMerchandiseAfterDiscounts();
        $beforeDiscounts = $afterDiscounts ? ($discount === null ? null : $merchandise + $discount) : $merchandise;
        $net = $afterDiscounts ? $merchandise : ($discount === null ? null : $merchandise - $discount);

        $products = [];
        $productsTotal = 0;

        if ($items !== null) {
            foreach ($items as $item) {
                foreach ($this->productLines($item) as $line) {
                    $products[] = $line;
                }

                $productsTotal += $item['amount'];
            }

            if ($beforeDiscounts !== null && $beforeDiscounts > $productsTotal) {
                $products[] = $this->otherItemsLine($beforeDiscounts - $productsTotal);
                $productsTotal = $beforeDiscounts;
            }
        } else {
            $productsTotal = $beforeDiscounts ?? $merchandise;
            $products[] = $this->merchandiseLine($productsTotal);
        }

        $discountValue = 0;

        if ($net !== null) {
            $gap = $net - $productsTotal;

            if ($gap < 0) {
                $discountValue = $gap;
            } elseif ($gap > 0) {
                $products[] = $this->otherItemsLine($gap);
                $productsTotal += $gap;
            }
        }

        $remainder = $total - ($productsTotal + $discountValue + $shipping + $tax);

        if ($remainder < 0 && !$included && $breakdown->detectsIncludedTax() && -$remainder <= $tax) {
            // A shortfall no larger than the tax means the prices included
            // it. The item lines cannot say how much of it each one held, so
            // the merchandise becomes one line with the tax taken out.
            $productsTotal += $remainder;
            $products = [$this->merchandiseLine($productsTotal)];
            $remainder = 0;
        }

        if ($remainder < 0) {
            $discountValue += $remainder;
            $remainder = 0;
        }

        if ($productsTotal < 0) {
            return null;
        }

        $lines = $products;

        if ($discountValue < 0) {
            $lines[] = $this->line('Discount', 'Discount Total', 'discount', $discountValue);
        }

        if ($shipping > 0) {
            $lines[] = $this->line('Shipping', 'Shipping Fees', 'shipping', $shipping);
        }

        if ($tax > 0) {
            $lines[] = $this->line('Taxes', 'Total taxes', 'tax', $tax);
        }

        if ($remainder > 0) {
            $lines[] = $this->line('Other charges', 'Tips, duties, and other charges', 'fee', $remainder);
        }

        return $lines;
    }

    /**
     * Reads the payload's line items, or null when they cannot all be read.
     *
     * @param OrderLineItems|null $declared Where the line items are.
     * @param array<string, mixed> $data The payload root.
     * @param bool $included Whether the order's prices include tax.
     * @param string $format One of the OutcomeMapping::AMOUNT_* constants.
     * @param string $currency The order currency.
     * @param string[] $zeroDecimalCurrencies Zero-decimal currency codes.
     * @return list<array{amount: int, quantity: int, name: string, productId: ?string, variantId: ?string, lineId: ?string, sku: ?string}>|null
     */
    protected function readItems(
        ?OrderLineItems $declared,
        array           $data,
        bool            $included,
        string          $format,
        string          $currency,
        array           $zeroDecimalCurrencies
    ): ?array {
        if ($declared === null) {
            return null;
        }

        $list = $this->reader->get($data, $declared->getListPath());

        if (!is_array($list) || $list === [] || count($list) > Limits::MAX_LINE_ITEMS - self::RESERVED_LINES) {
            return null;
        }

        // An included-tax order needs each line's tax to take it out. A
        // recipe that cannot name it gets one merchandise line instead.
        if ($included && $declared->getIncludedTax() === []) {
            return null;
        }

        $items = [];

        foreach ($list as $entry) {
            if (!is_array($entry)) {
                return null;
            }

            $quantityPath = $declared->getQuantityPath();
            $quantity = $quantityPath === null ? 1 : $this->reader->get($entry, $quantityPath);
            $quantity = is_int($quantity) || (is_string($quantity) && ctype_digit($quantity)) ? (int) $quantity : 0;
            $amount = $this->amounts->read($entry, PayloadAmount::at($declared->getAmountPath()), $format, $currency, $zeroDecimalCurrencies);

            if ($amount === null || $quantity < 1 || $quantity > Limits::MAX_QUANTITY) {
                return null;
            }

            if ($declared->isAmountUnitPrice()) {
                $amount *= $quantity;
            }

            if ($included) {
                $lineTax = $this->amounts->first($entry, $declared->getIncludedTax(), $format, $currency, $zeroDecimalCurrencies);

                if ($lineTax === null) {
                    return null;
                }

                $amount -= $lineTax;
            }

            $amount -= $this->amounts->first($entry, $declared->getInclusiveTax(), $format, $currency, $zeroDecimalCurrencies) ?? 0;

            if ($amount < 0 || $amount > Limits::MAX_MONEY_MINOR) {
                return null;
            }

            $name = null;

            foreach ($declared->getNamePaths() as $path) {
                $candidate = $this->reader->get($entry, $path);

                if (is_string($candidate) && trim($candidate) !== '') {
                    $name = trim($candidate);

                    break;
                }
            }

            $sku = $declared->getSkuPath() === null ? null : $this->commerce->firstStringValue($entry, [$declared->getSkuPath()]);
            $lineIdPath = $declared->getLineIdPath();

            $items[] = [
                'amount' => $amount,
                'quantity' => $quantity,
                'name' => $name ?? 'Item',
                'productId' => $this->commerce->firstStringValue($entry, $declared->getProductIdPaths()),
                'variantId' => $this->commerce->firstStringValue($entry, $declared->getVariantIdPaths()),
                'lineId' => $lineIdPath === null ? null : $this->commerce->firstStringValue($entry, [$lineIdPath]),
                'sku' => $sku,
            ];
        }

        return $items;
    }

    /**
     * The product lines for one item.
     *
     * Lines record a whole-cent value per unit. When the line amount does not
     * divide evenly by the quantity, the item becomes two lines whose units
     * differ by one cent, so the lines still add up to the exact amount.
     *
     * @param array{amount: int, quantity: int, name: string, productId: ?string, variantId: ?string, lineId: ?string, sku: ?string} $item
     * @return list<array<string, mixed>>
     */
    protected function productLines(array $item): array
    {
        $quantity = $item['quantity'];
        $unit = intdiv($item['amount'], $quantity);
        $leftover = $item['amount'] - $unit * $quantity;
        $name = self::text($item['name']);

        $attributes = [
            'productId' => $item['productId'],
            'variantId' => $item['variantId'],
            RecordedOrder::LINE_ID_ATTRIBUTE => $item['lineId'],
            'sku' => $item['sku'],
        ];

        $make = fn(int $value, int $count): array => [
            'name' => $name,
            'description' => self::text($count . ' X ' . $name),
            'type' => 'product',
            'value' => $value,
            'quantity' => $count,
            'externalId' => $item['productId'],
            'attributes' => $attributes,
        ];

        if ($leftover === 0) {
            return [$make($unit, $quantity)];
        }

        return [$make($unit, $quantity - $leftover), $make($unit + 1, $leftover)];
    }

    /**
     * One product line for merchandise the payload does not itemize.
     *
     * @param int $value The amount, in minor units.
     * @return array<string, mixed>
     */
    protected function merchandiseLine(int $value): array
    {
        return $this->line('Order', 'Order subtotal', 'product', $value);
    }

    /**
     * A product line for merchandise the item lines did not account for.
     *
     * @param int $value The amount, in minor units.
     * @return array<string, mixed>
     */
    protected function otherItemsLine(int $value): array
    {
        return $this->line('Other items', 'Items not listed on the order payload', 'product', $value);
    }

    /**
     * @return array<string, mixed>
     */
    protected function line(string $name, string $description, string $type, int $value): array
    {
        return [
            'name' => $name,
            'description' => $description,
            'type' => $type,
            'value' => $value,
            'quantity' => 1,
        ];
    }

    protected static function text(string $value): string
    {
        return mb_substr($value, 0, TransactionDetail::TEXT_MAX_LENGTH);
    }
}
