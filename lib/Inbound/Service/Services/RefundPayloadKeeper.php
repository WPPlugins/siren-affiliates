<?php

namespace Siren\Inbound\Service\Services;

use Siren\Inbound\Core\Models\OutcomeMapping;
use Siren\Inbound\Core\Models\PayloadAmount;
use Siren\Inbound\Core\Support\PayloadProjection;

/**
 * Keeps only what a refund mapping reads from a refund's body.
 *
 * A refund that arrives before its order is kept until the order is
 * recorded ({@see PendingRefundService}). Its body is cut down to the paths
 * the mapping reads: the order's id candidates, and what the refund rules
 * read to tell a whole refund from a partial one. That is the refunded
 * amount and its currency, the order amount when the body carries it, the
 * whole-refund flag, the refund's own id, and the refunded line ids,
 * quantities and amounts.
 * Nothing about the shopper is kept, such as a Stripe charge's billing
 * details or a Shopify refund's payment details.
 *
 * The kept copy reads the same as the whole body under the same mapping, so
 * replaying it decides the refund exactly as a live delivery would.
 *
 * @see \Siren\Inbound\Service\Services\RefundCoverageResolver Reads the same paths.
 */
class RefundPayloadKeeper
{
    public function __construct(protected PayloadProjection $projection)
    {
    }

    /**
     * @param array<mixed> $data The refund's body, at the mapping's data root.
     * @return array<mixed> What the mapping reads from it, and nothing more.
     */
    public function keep(OutcomeMapping $mapping, array $data): array
    {
        $kept = [];

        foreach ($mapping->getExternalIdPaths() as $path) {
            $kept = $this->projection->keep($data, $path, $kept);
        }

        $coverage = $mapping->getRefundCoverage();

        if ($coverage === null) {
            return $this->projection->finish($kept);
        }

        $amounts = array_merge(
            $coverage->getRefunded(),
            $coverage->getOrderAmount(),
            $coverage->getRefundedItemsInOrderCurrency(),
            $coverage->getRefundedItemsInRefundCurrency()
        );

        foreach ($amounts as $amount) {
            $kept = $this->keepAmount($data, $amount, $kept);
        }

        $paths = array_merge(
            [
                $coverage->getCurrencyPath(),
                $coverage->getRefundCurrencyPath(),
                $coverage->getRefundedItemsCurrencyPath(),
                $coverage->getWholeRefundFlagPath(),
                // The refund's own id, so a replay is recorded once and its
                // notes name the refund.
                $coverage->getRefundIdPath(),
            ],
            $coverage->getOrderCurrencyPaths()
        );

        foreach ($paths as $path) {
            if ($path !== null && $path !== '') {
                $kept = $this->projection->keep($data, $path, $kept);
            }
        }

        $itemsPath = $coverage->getRefundedItemsPath();

        if ($itemsPath !== null) {
            $lineIdPath = (string) $coverage->getRefundedLineIdPath();
            $quantityPath = (string) $coverage->getRefundedQuantityPath();
            $lineAmountPath = $coverage->getRefundedLineAmountPath();

            $kept = $this->projection->keepEach(
                $data,
                $itemsPath,
                function (array $item) use ($lineIdPath, $quantityPath, $lineAmountPath): array {
                    $one = $this->projection->keep($item, $quantityPath, $this->projection->keep($item, $lineIdPath));

                    // The money returned for the item, so the replayed refund
                    // comes off the right line.
                    return $lineAmountPath === null ? $one : $this->projection->keep($item, $lineAmountPath, $one);
                },
                $kept
            );
        }

        return $this->projection->finish($kept);
    }

    /**
     * @param array<mixed> $data
     * @param array<mixed> $kept
     * @return array<mixed>
     */
    protected function keepAmount(array $data, PayloadAmount $amount, array $kept): array
    {
        if (!$amount->isSum()) {
            return $this->projection->keep($data, (string) $amount->getPath(), $kept);
        }

        return $this->projection->keepEach(
            $data,
            (string) $amount->getListPath(),
            function (array $entry) use ($amount): array {
                $one = [];

                foreach ($amount->getWhere() as $guard) {
                    $one = $this->projection->keep($entry, $guard['path'], $one);
                }

                $item = $amount->getItem();

                return $item instanceof PayloadAmount
                    ? $this->keepAmount($entry, $item, $one)
                    : $this->projection->keep($entry, (string) $item, $one);
            },
            $kept
        );
    }
}
