<?php

namespace Siren\Transactions\Engine\Core\Services;

use Siren\Commerce\Helpers\MoneyMath;
use Siren\Commerce\Models\RefundDetails;
use Siren\Commerce\Models\RefundedLine;
use Siren\Transactions\Core\Enums\RefundLines;

/**
 * Works out which of a sale's lines a refund gives back, and how much of each.
 *
 * Pure arithmetic on the lines already recorded, so it can be checked without
 * a database. Each sale line has a remaining value (its value times quantity,
 * less what earlier refunds gave back of it) and remaining units. A refund
 * never gives back more of a line than remains of it.
 *
 * How the refund is read depends on what the platform said:
 *
 * - Whole. Everything that remains of every line goes back.
 * - Named lines. Each named line gives back its quantity at the line's unit
 *   price. When the platform's amount for the line is less, because the line
 *   was sold at a discount, the difference goes back to the order's discount
 *   lines, so the sale's items and discounts stay in proportion. Money the
 *   platform refunded beyond the named lines, such as shipping or tax, goes to
 *   the shipping, fee, and tax lines, and after them to the whole order.
 * - Money only, or lines Siren cannot find among the sale's. The amount is
 *   spread over every line in proportion to what remains of it, discounts
 *   included, so every line keeps the same share of the order.
 * - A running total (Stripe). Only the part above what earlier refunds already
 *   gave back is new.
 *
 * @see RefundLineRecorder
 */
class RefundAllocator
{
    /** The line types money beyond the named lines goes to first. */
    public const EXTRA_TYPES = ['shipping', 'fee', 'tax'];

    /**
     * @param list<array{id: int, type: string, value: int, quantity: int, units: string, name?: string, lineId?: ?string, sku?: ?string}> $saleLines The sale's own lines. Value is per unit.
     * @param list<array{refundOf: int, value: int, refundedQuantity: int}> $refundLines The refund lines already recorded. Value is negative when money went back.
     * @param RefundDetails $refund What the platform said.
     * @param bool $whole Give back everything that remains.
     * @return array{allocations: list<array{detailId: int, money: int, quantity: int}>, amount: int, unmatched: int} Money is positive when it goes back to the customer.
     */
    public function allocate(array $saleLines, array $refundLines, RefundDetails $refund, bool $whole): array
    {
        $remaining = [];
        $remainingUnits = [];
        $byId = [];

        foreach ($saleLines as $line) {
            $id = $line['id'];
            $byId[$id] = $line;
            $remaining[$id] = MoneyMath::lineTotal($line['value'], $line['quantity']);
            $remainingUnits[$id] = max(0, $line['quantity']);
        }

        $alreadyRefunded = 0;

        foreach ($refundLines as $line) {
            $alreadyRefunded -= $line['value'];

            if (!isset($remaining[$line['refundOf']])) {
                continue;
            }

            $remaining[$line['refundOf']] += $line['value'];
            $remainingUnits[$line['refundOf']] = max(0, $remainingUnits[$line['refundOf']] - $line['refundedQuantity']);
        }

        $net = array_sum($remaining);

        if ($whole) {
            // An order whose money has all gone back has nothing left to
            // refund, even when units of a line refunded by money alone
            // remain. Writing them would add a refund of nothing.
            if (array_filter($remaining, fn(int $value) => $value !== 0) === []) {
                return $this->result([], 0);
            }

            return $this->result($this->everything($remaining, $remainingUnits), 0);
        }

        $amount = $refund->getAmount();

        if ($refund->isCumulative() && $amount !== null) {
            $amount -= $alreadyRefunded;

            if ($amount <= 0) {
                return $this->result([], 0);
            }
        }

        if ($net <= 0) {
            return $this->result([], 0);
        }

        if ($amount !== null && $amount >= $net) {
            return $this->result($this->everything($remaining, $remainingUnits), 0);
        }

        $allocations = [];
        $unmatched = 0;
        $matched = 0;
        $lineMoney = 0;

        if (!$refund->isCumulative()) {
            foreach ($refund->getLines() as $refunded) {
                $ids = $this->match($refunded, $byId, $remaining, $remainingUnits);

                if ($ids === []) {
                    $unmatched++;
                    continue;
                }

                $matched++;
                $lineMoney += $this->giveBackLine($refunded, $ids, $byId, $remaining, $remainingUnits, $allocations);
            }
        }

        // The platform gave back less than its lines say, as when a merchant
        // lowers a refund below the items' price. The lines give back their
        // units, and their money is cut to the amount.
        if ($amount !== null && $lineMoney > $amount) {
            $allocations = $this->scaledTo($allocations, $amount, $lineMoney);
            $lineMoney = $amount;
        }

        // Money beyond the named lines: shipping, fees and tax first, then
        // the whole order. Money with no line Siren could find is spread
        // over the whole order.
        $extra = $amount === null ? 0 : $amount - $lineMoney;

        if ($extra > 0 && $matched > 0) {
            $extra = $this->spread($extra, $this->positive($remaining, fn(int $id) => in_array($byId[$id]['type'], self::EXTRA_TYPES, true)), $remaining, $allocations, true);
        }

        if ($extra > 0) {
            $this->spread($extra, $remaining, $remaining, $allocations, false);
        }

        return $this->result($allocations, $unmatched);
    }

    /**
     * Everything that remains of every line.
     *
     * @param array<int, int> $remaining
     * @param array<int, int> $remainingUnits
     * @return list<array{detailId: int, money: int, quantity: int}>
     */
    protected function everything(array $remaining, array $remainingUnits): array
    {
        $allocations = [];

        foreach ($remaining as $id => $value) {
            if ($value === 0 && ($remainingUnits[$id] ?? 0) === 0) {
                continue;
            }

            $allocations[] = ['detailId' => $id, 'money' => $value, 'quantity' => $remainingUnits[$id] ?? 0];
        }

        return $allocations;
    }

    /**
     * The sale lines a refunded line names, with what remains of them.
     *
     * @param array<int, array<string, mixed>> $byId
     * @param array<int, int> $remaining
     * @param array<int, int> $remainingUnits
     * @return list<int>
     */
    protected function match(RefundedLine $refunded, array $byId, array $remaining, array $remainingUnits): array
    {
        $detailId = $refunded->getDetailId();

        if ($detailId !== null && isset($byId[$detailId]) && !RefundLines::isRefund($byId[$detailId]['type'])) {
            return [$detailId];
        }

        foreach (['lineId' => $refunded->getLineId(), 'sku' => $refunded->getSku()] as $key => $wanted) {
            if ($wanted === null) {
                continue;
            }

            $ids = [];

            foreach ($byId as $id => $line) {
                $value = $line[$key] ?? null;

                if ($value !== null && (string) $value === $wanted && ($remaining[$id] > 0 || $remainingUnits[$id] > 0)) {
                    $ids[] = $id;
                }
            }

            if ($ids !== []) {
                return $ids;
            }
        }

        return [];
    }

    /**
     * Gives back one named line. A platform can split one order line into two
     * sale lines (when its amount does not divide by its quantity), so the
     * units are taken from each in turn.
     *
     * @param list<int> $ids The sale lines it matched.
     * @param array<int, array<string, mixed>> $byId
     * @param array<int, int> $remaining
     * @param array<int, int> $remainingUnits
     * @param list<array{detailId: int, money: int, quantity: int}> $allocations
     * @return int The money this line gave back.
     */
    protected function giveBackLine(RefundedLine $refunded, array $ids, array $byId, array &$remaining, array &$remainingUnits, array &$allocations): int
    {
        $unitsLeft = $refunded->getQuantity();
        $gross = [];
        $units = [];

        foreach ($ids as $id) {
            $take = min($unitsLeft, $remainingUnits[$id]);
            $unitsLeft -= $take;
            $units[$id] = $take;
            $gross[$id] = max(0, min($remaining[$id], MoneyMath::lineTotal($byId[$id]['value'], $take)));
        }

        $grossTotal = array_sum($gross);
        $wanted = $refunded->getAmount() ?? $grossTotal;

        if ($wanted <= 0 && array_sum($units) === 0) {
            return 0;
        }

        $given = 0;

        if ($wanted >= $grossTotal && $grossTotal > 0) {
            // The units at their price, and anything more spread over what
            // remains of the same lines.
            foreach ($ids as $id) {
                $this->add($allocations, $id, $gross[$id], $units[$id]);
                $remaining[$id] -= $gross[$id];
                $remainingUnits[$id] -= $units[$id];
                $given += $gross[$id];
            }

            $more = $wanted - $grossTotal;

            if ($more > 0) {
                $left = $this->spread($more, $this->positive($remaining, fn(int $id) => in_array($id, $ids, true)), $remaining, $allocations, true);
                $given += $more - $left;
            }

            return $given;
        }

        $discounts = $this->negative($remaining, fn(int $id) => ($byId[$id]['type'] ?? '') === 'discount');

        if ($grossTotal > 0 && $discounts !== [] && $refunded->getQuantity() > 0 && $grossTotal - $wanted <= -array_sum($discounts)) {
            // Sold at a discount: the units go back at their price, and the
            // discount on them goes back to the discount lines. Used only
            // when the discount lines can take the whole gap, so the money
            // given back is the platform's amount.
            $giveBack = $grossTotal - $wanted;

            foreach ($ids as $id) {
                $this->add($allocations, $id, $gross[$id], $units[$id]);
                $remaining[$id] -= $gross[$id];
                $remainingUnits[$id] -= $units[$id];
            }

            $this->spread(-$giveBack, $discounts, $remaining, $allocations, true);

            return $grossTotal - $giveBack;
        }

        // Money for the line, or part of its units' price: spread over the
        // matched lines in proportion to what remains of them.
        $weights = [];

        foreach ($ids as $id) {
            $weights[$id] = max(0, $remaining[$id]);
        }

        $left = $this->spread($wanted, $weights, $remaining, $allocations, true, $units);

        foreach ($ids as $id) {
            $remainingUnits[$id] -= $units[$id];
        }

        return $wanted - $left;
    }

    /**
     * Spreads money over lines in proportion to their weights, the remainder
     * of the division going to the heaviest line. Negative money spreads the
     * other way, as when a discount is given back.
     *
     * @param int $money The money to spread.
     * @param array<int, int> $weights Line id to weight.
     * @param array<int, int> $remaining Updated as money is spread.
     * @param list<array{detailId: int, money: int, quantity: int}> $allocations Added to.
     * @param bool $capped Never take a line past what remains of it.
     * @param array<int, int> $units Units to record with each line's money.
     * @return int The money that could not be spread.
     */
    protected function spread(int $money, array $weights, array &$remaining, array &$allocations, bool $capped, array $units = []): int
    {
        $total = array_sum($weights);

        if ($money === 0 || $weights === [] || $total === 0) {
            foreach ($units as $id => $count) {
                if ($count > 0) {
                    $this->add($allocations, $id, 0, $count);
                }
            }

            return $money;
        }

        $shares = [];

        foreach ($weights as $id => $weight) {
            $shares[$id] = self::share($money, $weight, $total);
        }

        $heaviest = array_search(max(array_map('abs', $weights)), array_map('abs', $weights), true);
        $shares[$heaviest] += $money - array_sum($shares);

        $spent = 0;

        foreach ($shares as $id => $share) {
            if ($capped) {
                $share = $money > 0 ? min($share, max(0, $remaining[$id])) : max($share, min(0, $remaining[$id]));
            }

            if ($share === 0 && ($units[$id] ?? 0) === 0) {
                continue;
            }

            $this->add($allocations, $id, $share, $units[$id] ?? 0);
            $remaining[$id] -= $share;
            $spent += $share;
        }

        return $money - $spent;
    }

    /**
     * Money times weight over total, rounded toward zero, without the
     * product overflowing an integer on a very large order.
     */
    protected static function share(int $money, int $weight, int $total): int
    {
        $fits = $money === 0 || $weight === 0
            || ($money !== PHP_INT_MIN && $weight !== PHP_INT_MIN && abs($weight) <= intdiv(PHP_INT_MAX, abs($money)));

        if ($fits) {
            return intdiv($money * $weight, $total);
        }

        return (int) ($money * ($weight / $total));
    }

    /**
     * The allocations with their money cut in proportion to add up to the
     * amount, each keeping its units. The remainder of the division goes to
     * the largest.
     *
     * @param list<array{detailId: int, money: int, quantity: int}> $allocations
     * @return list<array{detailId: int, money: int, quantity: int}>
     */
    protected function scaledTo(array $allocations, int $amount, int $total): array
    {
        if ($total <= 0) {
            return $allocations;
        }

        $scaled = [];
        $largest = null;
        $spent = 0;

        foreach ($allocations as $index => $allocation) {
            $money = self::share($amount, $allocation['money'], $total);
            $spent += $money;
            $scaled[] = ['detailId' => $allocation['detailId'], 'money' => $money, 'quantity' => $allocation['quantity']];

            if ($largest === null || abs($allocation['money']) > abs($allocations[$largest]['money'])) {
                $largest = $index;
            }
        }

        if ($largest !== null) {
            $scaled[$largest] = ['detailId' => $scaled[$largest]['detailId'], 'money' => $scaled[$largest]['money'] + $amount - $spent, 'quantity' => $scaled[$largest]['quantity']];
        }

        return $scaled;
    }

    /**
     * @param list<array{detailId: int, money: int, quantity: int}> $allocations
     */
    protected function add(array &$allocations, int $id, int $money, int $quantity): void
    {
        foreach ($allocations as $index => $allocation) {
            if ($allocation['detailId'] === $id) {
                $allocations[$index]['money'] += $money;
                $allocations[$index]['quantity'] += $quantity;

                return;
            }
        }

        $allocations[] = ['detailId' => $id, 'money' => $money, 'quantity' => $quantity];
    }

    /**
     * @param array<int, int> $remaining
     * @return array<int, int>
     */
    protected function positive(array $remaining, callable $keep): array
    {
        return array_filter($remaining, fn(int $value, int $id) => $value > 0 && $keep($id), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param array<int, int> $remaining
     * @return array<int, int>
     */
    protected function negative(array $remaining, callable $keep): array
    {
        return array_filter($remaining, fn(int $value, int $id) => $value < 0 && $keep($id), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param list<array{detailId: int, money: int, quantity: int}> $allocations
     * @return array{allocations: list<array{detailId: int, money: int, quantity: int}>, amount: int, unmatched: int}
     */
    protected function result(array $allocations, int $unmatched): array
    {
        $allocations = array_values(array_filter($allocations, fn(array $a) => $a['money'] !== 0 || $a['quantity'] > 0));

        return [
            'allocations' => $allocations,
            'amount' => array_sum(array_map(fn(array $a) => $a['money'], $allocations)),
            'unmatched' => $unmatched,
        ];
    }
}
