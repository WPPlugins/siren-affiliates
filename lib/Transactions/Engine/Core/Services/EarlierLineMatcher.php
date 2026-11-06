<?php

namespace Siren\Transactions\Engine\Core\Services;

use Siren\Commerce\Models\OrderLineReference;
use Siren\Transactions\Core\Enums\RefundLines;

/**
 * Pairs sale lines recorded without the platform's line id with the order's
 * lines, where the order leaves no doubt.
 *
 * A product line is paired by its SKU, then by its product id, then by its
 * name, and only when exactly one sale line and exactly one order line share
 * that value. Where both lines name a product, the products must agree too,
 * since a store can hand a SKU, or a name, from one product to another. A
 * sale line recorded before Siren kept its product id (2026-11-04) can't
 * show that, so its SKU pairs only when its name agrees as well. A fee is paired by its name the same way. A sale has one
 * shipping line, so it is paired with the order's one shipping line. A line
 * that could be either of two is left alone, and a later refund that names
 * it is spread over the order as before.
 *
 * Pure arithmetic on what it is given, so it can be checked without a
 * database.
 */
class EarlierLineMatcher
{
    /** The keys a line is paired by, best first. */
    protected const KEYS = ['sku', 'productId', 'name'];

    /**
     * @param list<array{id: int, type: string, name: string, sku: ?string, productId: ?string, lineId: ?string}> $saleLines
     * @param list<OrderLineReference> $orderLines
     * @return array<int, string> Sale line id to the platform's line id.
     */
    public function match(array $saleLines, array $orderLines): array
    {
        $taken = [];

        foreach ($saleLines as $line) {
            if ($line['lineId'] !== null && $line['lineId'] !== '') {
                $taken[$line['lineId']] = true;
            }
        }

        $pairs = [];

        foreach ([OrderLineReference::PRODUCT, OrderLineReference::FEE, OrderLineReference::SHIPPING] as $kind) {
            $sale = array_values(array_filter($saleLines, fn(array $line) => ($line['lineId'] === null || $line['lineId'] === '') && $this->kindOf($line['type']) === $kind));
            $order = array_values(array_filter($orderLines, fn(OrderLineReference $line) => $line->getKind() === $kind && !isset($taken[$line->getLineId()])));

            if ($sale === [] || $order === []) {
                continue;
            }

            if ($kind === OrderLineReference::SHIPPING) {
                if (count($sale) === 1 && count($order) === 1) {
                    $pairs[$sale[0]['id']] = $order[0]->getLineId();
                }

                continue;
            }

            foreach ($kind === OrderLineReference::FEE ? ['name'] : self::KEYS as $key) {
                foreach ($this->pairBy($key, $sale, $order) as $saleId => $lineId) {
                    $pairs[$saleId] = $lineId;
                    $sale = array_values(array_filter($sale, fn(array $line) => $line['id'] !== $saleId));
                    $order = array_values(array_filter($order, fn(OrderLineReference $line) => $line->getLineId() !== $lineId));
                }
            }
        }

        return $pairs;
    }

    /**
     * The pairs one key settles: values held by exactly one sale line and
     * exactly one order line.
     *
     * @param list<array{id: int, type: string, name: string, sku: ?string, productId: ?string, lineId: ?string}> $sale
     * @param list<OrderLineReference> $order
     * @return array<int, string>
     */
    protected function pairBy(string $key, array $sale, array $order): array
    {
        $saleByValue = [];
        $orderByValue = [];

        $saleProducts = [];
        $orderProducts = [];
        $saleNames = [];
        $orderNames = [];

        foreach ($sale as $line) {
            $value = self::normal($line[$key] ?? null);
            $saleProducts[$line['id']] = self::normal($line['productId'] ?? null);
            $saleNames[$line['id']] = self::normal($line['name']);

            if ($value !== null) {
                $saleByValue[$value][] = $line['id'];
            }
        }

        foreach ($order as $line) {
            $orderProducts[$line->getLineId()] = $line->getProductId();
            $orderNames[$line->getLineId()] = self::normal($line->getName());
            $value = self::normal(match ($key) {
                'sku' => $line->getSku(),
                'productId' => $line->getProductId(),
                default => $line->getName(),
            });

            if ($value !== null) {
                $orderByValue[$value][] = $line->getLineId();
            }
        }

        $pairs = [];

        foreach ($saleByValue as $value => $ids) {
            if (count($ids) !== 1 || count($orderByValue[$value] ?? []) !== 1) {
                continue;
            }

            $saleProduct = $saleProducts[$ids[0]] ?? null;
            $orderProduct = $orderProducts[$orderByValue[$value][0]] ?? null;

            if ($saleProduct !== null && $orderProduct !== null && $saleProduct !== $orderProduct) {
                continue;
            }

            // Without the sale's product, a SKU pairs only with its name.
            if ($key !== 'name' && $saleProduct === null && $saleNames[$ids[0]] !== $orderNames[$orderByValue[$value][0]]) {
                continue;
            }

            $pairs[$ids[0]] = $orderByValue[$value][0];
        }

        return $pairs;
    }

    protected function kindOf(string $type): ?string
    {
        if (RefundLines::isRefund($type)) {
            return null;
        }

        if (in_array($type, RefundLines::ITEM_TYPES, true)) {
            return OrderLineReference::PRODUCT;
        }

        return match ($type) {
            'shipping' => OrderLineReference::SHIPPING,
            'fee' => OrderLineReference::FEE,
            default => null,
        };
    }

    protected static function normal(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
