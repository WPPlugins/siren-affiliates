<?php

namespace Siren\Transactions\Rest\Service\Services;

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
        if (!is_array($detail) || ($detail !== [] && array_is_list($detail))) {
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
            $value = IsWholeNumber::parse($detail['value']);

            if ($value === null || abs($value) > Limits::MAX_MONEY_MINOR) {
                $failures[] = ['field' => 'value', 'message' => 'must be a whole number of minor units from -' . Limits::MAX_MONEY_MINOR . ' to ' . Limits::MAX_MONEY_MINOR];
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
        if (!is_array($attributes) || ($attributes !== [] && array_is_list($attributes))) {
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
     * Checks that the lines add up to an amount inside the limit.
     *
     * @param array<int, array<string, mixed>> $details
     */
    public static function total(array $details): ?string
    {
        $total = 0;

        foreach ($details as $detail) {
            $total += abs((int) IsWholeNumber::parse($detail['value'])) * max(1, (int) IsWholeNumber::parse($detail['quantity'] ?? 1));
        }

        return $total > Limits::MAX_MONEY_MINOR
            ? 'must add up to no more than ' . Limits::MAX_MONEY_MINOR . ' minor units across all lines'
            : null;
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
            $units = $detail['units'] ?? '';

            if ($units !== '' && !in_array($units, $known, true)) {
                return "has a line ($position) whose units is not a currency code this organization uses";
            }
        }

        return null;
    }
}
