<?php

namespace Siren\Inbound\Service\Services;

use Siren\Inbound\Core\Interfaces\CommerceMappingService;
use Siren\Inbound\Core\Models\PayloadAmount;
use Siren\Inbound\Core\Support\JsonPathReader;

/**
 * Reads declared {@see PayloadAmount}s out of a webhook payload, in minor units.
 *
 * Each amount is normalized with the order's amount format, so a Shopify
 * decimal string and a Stripe minor-unit integer both come out as cents.
 * Candidates are tried in order and the first the payload carries wins. A
 * field that is missing or not a number does not count as carried.
 *
 * @see \Siren\Inbound\Service\Services\OrderLinesBuilder
 * @see \Siren\Inbound\Service\Services\RefundCoverageResolver
 */
class PayloadAmountReader
{
    protected JsonPathReader $reader;
    protected CommerceMappingService $commerce;

    public function __construct(JsonPathReader $reader, CommerceMappingService $commerce)
    {
        $this->reader = $reader;
        $this->commerce = $commerce;
    }

    /**
     * Reads the first candidate the payload carries.
     *
     * @param array<mixed> $data The payload (or one entry of a list in it).
     * @param PayloadAmount[] $candidates The candidates, in order.
     * @param string $format One of the OutcomeMapping::AMOUNT_* constants.
     * @param string $currency The order currency, for zero-decimal scaling.
     * @param string[] $zeroDecimalCurrencies Zero-decimal currency codes.
     * @return int|null The amount in minor units, or null when no candidate is carried.
     */
    public function first(array $data, array $candidates, string $format, string $currency, array $zeroDecimalCurrencies): ?int
    {
        foreach ($candidates as $candidate) {
            $value = $this->read($data, $candidate, $format, $currency, $zeroDecimalCurrencies);

            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Reads one amount.
     *
     * @param array<mixed> $data The payload (or one entry of a list in it).
     * @param PayloadAmount $amount The amount.
     * @param string $format One of the OutcomeMapping::AMOUNT_* constants.
     * @param string $currency The order currency, for zero-decimal scaling.
     * @param string[] $zeroDecimalCurrencies Zero-decimal currency codes.
     * @return int|null The amount in minor units, or null when the payload does not carry it.
     */
    public function read(array $data, PayloadAmount $amount, string $format, string $currency, array $zeroDecimalCurrencies): ?int
    {
        if (!$amount->isSum()) {
            $raw = $this->reader->get($data, (string) $amount->getPath());

            return self::isNumber($raw)
                ? $this->commerce->normalizeToCents($raw, $format, $currency, $zeroDecimalCurrencies)
                : null;
        }

        $list = $this->reader->get($data, (string) $amount->getListPath());

        if (!is_array($list)) {
            return null;
        }

        $sum = 0;

        foreach ($list as $entry) {
            if (!is_array($entry) || !$this->passes($entry, $amount->getWhere())) {
                continue;
            }

            $item = $amount->getItem();

            if ($item instanceof PayloadAmount) {
                $sum += $this->read($entry, $item, $format, $currency, $zeroDecimalCurrencies) ?? 0;

                continue;
            }

            $raw = $this->reader->get($entry, (string) $item);

            if (self::isNumber($raw)) {
                $sum += $this->commerce->normalizeToCents($raw, $format, $currency, $zeroDecimalCurrencies);
            }
        }

        return $sum;
    }

    /**
     * Whether a raw payload value is a number, or a string holding one.
     *
     * @param mixed $raw
     */
    public static function isNumber($raw): bool
    {
        return is_int($raw) || is_float($raw) || (is_string($raw) && is_numeric(trim($raw)));
    }

    /**
     * @param array<mixed> $entry
     * @param array<int, array{path: string, equals: mixed}> $where
     */
    protected function passes(array $entry, array $where): bool
    {
        foreach ($where as $guard) {
            if ($this->reader->get($entry, $guard['path']) !== $guard['equals']) {
                return false;
            }
        }

        return true;
    }
}
