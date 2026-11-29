<?php

namespace Siren\Transactions\Rest\Service\Services;

use Siren\Commerce\Helpers\MoneyMath;
use Siren\Core\Support\ArrayShape;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;

/**
 * Checks one line of a transaction entered through the API.
 */
class TransactionDetailChecks
{
    /** Most lines one transaction may carry. */
    public const MAX_DETAILS = Limits::MAX_LINE_ITEMS;

    /** Most attributes one line may carry. */
    public const MAX_ATTRIBUTES = 50;

    /**
     * A line is `{name, description, type, value, quantity, units, attributes}`.
     *
     * `value` is in minor units. It may be negative, because a discount line
     * is entered that way, but it is bounded. `quantity` is a whole number
     * from 0 to the quantity limit.
     *
     * @param mixed $detail
     * @return array<int, array{field: string, message: string}>
     */
    public static function detail($detail): array
    {
        if (!is_array($detail) || ($detail !== [] && ArrayShape::isList($detail))) {
            return [['field' => '', 'message' => 'must be an object with name, type and value']];
        }

        $failures = [];

        foreach (['name', 'description', 'type', 'units'] as $field) {
            if (!array_key_exists($field, $detail) || $detail[$field] === null) {
                continue;
            }

            if (!is_string($detail[$field]) || mb_strlen($detail[$field]) > TransactionDetail::TEXT_MAX_LENGTH) {
                $failures[] = ['field' => $field, 'message' => 'must be text of ' . TransactionDetail::TEXT_MAX_LENGTH . ' characters or fewer'];
            }
        }

        if (!array_key_exists('value', $detail)) {
            $failures[] = ['field' => 'value', 'message' => 'is required'];
        } else {
            // The size of the amount depends on the line's currency, and
            // {@see self::amounts()} checks it once the lines are known to be
            // well formed. Here it only has to be a whole number.
            if (IsWholeNumber::parse($detail['value']) === null) {
                $failures[] = ['field' => 'value', 'message' => 'must be a whole number'];
            }
        }

        if (array_key_exists('quantity', $detail) && $detail['quantity'] !== null) {
            $quantity = IsWholeNumber::parse($detail['quantity']);

            if ($quantity === null || $quantity < 0 || $quantity > Limits::MAX_QUANTITY) {
                $failures[] = ['field' => 'quantity', 'message' => 'must be a whole number from 0 to ' . Limits::MAX_QUANTITY];
            }
        }

        if (array_key_exists('attributes', $detail) && $detail['attributes'] !== null) {
            $failures = array_merge($failures, self::attributes($detail['attributes']));
        }

        return $failures;
    }

    /**
     * Attributes are an object of short keys to values. A value that is a
     * list or an object is stored as JSON, and has to fit the column too.
     *
     * @param mixed $attributes
     * @return array<int, array{field: string, message: string}>
     */
    protected static function attributes($attributes): array
    {
        if (!is_array($attributes) || ($attributes !== [] && ArrayShape::isList($attributes))) {
            return [['field' => 'attributes', 'message' => 'must be an object']];
        }

        if (count($attributes) > self::MAX_ATTRIBUTES) {
            return [['field' => 'attributes', 'message' => 'must hold ' . self::MAX_ATTRIBUTES . ' entries or fewer']];
        }

        $failures = [];

        foreach ($attributes as $key => $value) {
            $stored = is_array($value) ? (string) json_encode($value) : (is_scalar($value) || $value === null ? (string) $value : null);

            if (mb_strlen((string) $key) > TransactionDetailAttribute::DETAIL_KEY_LENGTH) {
                $failures[] = ['field' => 'attributes', 'message' => 'keys must be ' . TransactionDetailAttribute::DETAIL_KEY_LENGTH . ' characters or fewer'];
            } elseif ($stored === null || mb_strlen($stored) > TransactionDetailAttribute::VALUE_LENGTH) {
                $failures[] = ['field' => "attributes.$key", 'message' => 'must be ' . TransactionDetailAttribute::VALUE_LENGTH . ' characters or fewer once stored'];
            }
        }

        return $failures;
    }

    /**
     * Checks each line, and the lines of each currency together, against the
     * limit of that currency.
     *
     * A `value` is a stored amount. The limit is the same number of whole
     * units in every currency, so the largest stored amount differs: cents
     * for dollars reach 99,999,999,999 and whole points reach 999,999,999.
     * The caller supplies that ceiling for a currency code, from
     * {@see \Siren\Commerce\Services\CurrencyAmountService::maxStored()}.
     *
     * @param array<int, array<string, mixed>> $details
     * @param callable(string): int $maxStoredFor The largest stored amount for a currency code. '' is the default currency.
     */
    public static function amounts(array $details, callable $maxStoredFor): ?string
    {
        $totals = [];

        foreach ($details as $detail) {
            $units = is_string($detail['units'] ?? null) ? strtoupper(trim($detail['units'])) : '';
            $max = $maxStoredFor($units);
            $value = abs((int) IsWholeNumber::parse($detail['value']));

            if ($value > $max) {
                return 'must hold values from -' . $max . ' to ' . $max . ($units !== '' ? ' in ' . $units : '');
            }

            $line = MoneyMath::lineTotal($value, max(1, (int) IsWholeNumber::parse($detail['quantity'] ?? 1)));
            $totals[$units] = MoneyMath::add($totals[$units] ?? 0, $line);

            if ($totals[$units] > $max) {
                return 'must add up to no more than ' . $max . ($units !== '' ? ' in ' . $units : '') . ' across all lines';
            }
        }

        return null;
    }

    /**
     * Checks that every line's `units`, when it names one, is a currency the
     * organization has. An empty value means the default currency.
     *
     * @param array<int, array<string, mixed>> $details
     * @param array<int, string> $currencyCodes
     */
    public static function units(array $details, array $currencyCodes): ?string
    {
        $known = array_map('strval', $currencyCodes);

        foreach ($details as $position => $detail) {
            $units = is_string($detail['units'] ?? null) ? strtoupper(trim($detail['units'])) : '';

            if ($units !== '' && !in_array($units, $known, true)) {
                return "has a line ($position) whose units is not a currency code this organization uses";
            }
        }

        return null;
    }
}
