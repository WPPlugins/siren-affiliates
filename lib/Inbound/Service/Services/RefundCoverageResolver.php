<?php

namespace Siren\Inbound\Service\Services;

use Siren\Inbound\Core\Models\RecordedOrder;
use Siren\Inbound\Core\Models\RefundAssessment;
use Siren\Inbound\Core\Models\RefundCoverage;
use Siren\Inbound\Core\Support\JsonPathReader;

/**
 * Decides whether a refund payload covers the whole order.
 *
 * Applies the tests a {@see RefundCoverage} declares. Anything it cannot prove
 * is a whole refund is partial, which takes off the rewards only what the
 * refund gave back. That keeps a misread payload from reversing a commission
 * that was earned.
 *
 * The recorded order is passed as a callback, so a payload that carries its
 * own order amount (Stripe) never reads the transaction's lines.
 *
 * @see \Siren\Inbound\Service\Sources\GenericCommerceSource::mapRefund()
 */
class RefundCoverageResolver
{
    protected JsonPathReader $reader;
    protected PayloadAmountReader $amounts;

    public function __construct(JsonPathReader $reader, PayloadAmountReader $amounts)
    {
        $this->reader = $reader;
        $this->amounts = $amounts;
    }

    /**
     * Assesses one refund.
     *
     * @param RefundCoverage $coverage The refund mapping's coverage rules.
     * @param array<string, mixed> $data The payload root.
     * @param callable(): ?RecordedOrder $recorded Reads what Siren recorded for the order.
     * @return RefundAssessment
     */
    public function assess(RefundCoverage $coverage, array $data, callable $recorded): RefundAssessment
    {
        $currencyPath = $coverage->getCurrencyPath();
        $currency = $currencyPath === null ? '' : (string) $this->reader->get($data, $currencyPath, '');
        $read = fn(array $candidates): ?int => $candidates === []
            ? null
            : $this->amounts->first(
                $data,
                $candidates,
                $coverage->getAmountFormat(),
                $currency,
                $coverage->getZeroDecimalCurrencies()
            );

        $refunded = $read($coverage->getRefunded());
        $flagPath = $coverage->getWholeRefundFlagPath();
        [$inOrderCurrency, $converted] = $refunded === null ? [null, false] : $this->inOrderCurrency($coverage, $data, $refunded, $read);

        if ($flagPath !== null && $this->reader->get($data, $flagPath) === true) {
            return RefundAssessment::whole($refunded, $read($coverage->getOrderAmount()), 'The platform marks the whole order refunded.', $inOrderCurrency);
        }

        if ($refunded === null) {
            return RefundAssessment::partial(null, null, 'The refund amount could not be read from the payload.');
        }

        // A payload that carries its own order amount (a Stripe charge) is
        // compared with it directly. Both are in the charge's currency.
        $payloadOrder = $read($coverage->getOrderAmount());

        if ($payloadOrder !== null) {
            return $payloadOrder > 0 && $refunded >= $payloadOrder
                ? RefundAssessment::whole($refunded, $payloadOrder, 'The refund covers the order total.', $inOrderCurrency)
                : RefundAssessment::partial($refunded, $payloadOrder, 'The refund is less than the order total.', $inOrderCurrency);
        }

        $order = $recorded();

        if ($order === null) {
            return RefundAssessment::partial($refunded, null, 'The order total could not be found to compare the refund with.', $inOrderCurrency);
        }

        if (
            $coverage->getRefundedItemsPath() !== null
            && $this->refundsEveryItem($coverage, $data, $order)
            && ($inOrderCurrency === null
                ? $refunded > 0
                : self::reaches($inOrderCurrency, $order->getMerchandise(), $converted))
        ) {
            return RefundAssessment::whole($refunded, $order->getTotal(), 'Every item on the order was refunded, with the money for them.', $inOrderCurrency);
        }

        if ($inOrderCurrency !== null && $order->getTotal() > 0 && self::reaches($inOrderCurrency, $order->getTotal(), $converted)) {
            return RefundAssessment::whole($refunded, $order->getTotal(), 'The refund covers the order total.', $inOrderCurrency);
        }

        return RefundAssessment::partial(
            $refunded,
            $order->getTotal(),
            $inOrderCurrency === null
                ? 'The refund could not be put in the currency the order was recorded in, and it does not return every item.'
                : 'The refund is less than the order total.',
            $inOrderCurrency
        );
    }

    /**
     * Whether an amount reaches a target, allowing for conversion rounding when it was converted.
     */
    protected static function reaches(int $amount, int $target, bool $converted): bool
    {
        if ($converted) {
            return $amount + max(1, intdiv($target, 200)) >= $target;
        }

        return $amount >= $target;
    }

    /**
     * Puts the refunded amount in the order's currency.
     *
     * @param RefundCoverage $coverage
     * @param array<string, mixed> $data
     * @param int $refunded The refunded amount, in the refund's currency.
     * @param callable(array<int, \Siren\Inbound\Core\Models\PayloadAmount>): ?int $read
     * @return array{0: int|null, 1: bool} The amount in the order's currency, or null when it cannot be known, and whether it was converted.
     */
    protected function inOrderCurrency(RefundCoverage $coverage, array $data, int $refunded, callable $read): array
    {
        $refundPath = $coverage->getRefundCurrencyPath();

        if ($refundPath === null && $coverage->getOrderCurrencyPaths() === []) {
            return [$refunded, false];
        }

        $refundCurrency = $refundPath === null ? null : $this->reader->get($data, $refundPath);
        $orderCurrency = $this->firstString($data, $coverage->getOrderCurrencyPaths());

        if (!is_string($refundCurrency) || $refundCurrency === '' || $orderCurrency === null) {
            return [null, false];
        }

        if (strtolower($refundCurrency) === strtolower($orderCurrency)) {
            return [$refunded, false];
        }

        // Paid back in the shopper's currency. The refunded items carry their
        // value in both currencies, which gives the rate.
        $itemsCurrencyPath = $coverage->getRefundedItemsCurrencyPath();
        $itemsCurrency = $itemsCurrencyPath === null ? null : $this->reader->get($data, $itemsCurrencyPath);
        $inOrder = $read($coverage->getRefundedItemsInOrderCurrency());
        $inRefund = $read($coverage->getRefundedItemsInRefundCurrency());

        if (
            !is_string($itemsCurrency)
            || strtolower($itemsCurrency) !== strtolower($refundCurrency)
            || $inOrder === null
            || $inRefund === null
            || $inOrder <= 0
            || $inRefund <= 0
        ) {
            return [null, false];
        }

        return [(int) round($refunded * $inOrder / $inRefund), true];
    }

    /**
     * @param array<string, mixed> $data
     * @param string[] $paths
     */
    protected function firstString(array $data, array $paths): ?string
    {
        foreach ($paths as $path) {
            $candidate = $this->reader->get($data, $path);

            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Whether the refund returns at least the recorded quantity of every recorded item.
     *
     * @param RefundCoverage $coverage
     * @param array<string, mixed> $data
     * @param RecordedOrder|null $recorded
     */
    protected function refundsEveryItem(RefundCoverage $coverage, array $data, ?RecordedOrder $recorded): bool
    {
        if ($recorded === null || $recorded->getUnidentifiedProductLines() > 0 || $recorded->getLineQuantities() === []) {
            return false;
        }

        $list = $this->reader->get($data, (string) $coverage->getRefundedItemsPath());

        if (!is_array($list)) {
            return false;
        }

        $refunded = [];

        foreach ($list as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $lineId = $this->reader->get($entry, (string) $coverage->getRefundedLineIdPath());
            $quantity = $this->reader->get($entry, (string) $coverage->getRefundedQuantityPath());

            if ((!is_string($lineId) && !is_int($lineId)) || !is_int($quantity)) {
                continue;
            }

            $refunded[(string) $lineId] = ($refunded[(string) $lineId] ?? 0) + $quantity;
        }

        foreach ($recorded->getLineQuantities() as $lineId => $quantity) {
            if (($refunded[(string) $lineId] ?? 0) < $quantity) {
                return false;
            }
        }

        return true;
    }
}
