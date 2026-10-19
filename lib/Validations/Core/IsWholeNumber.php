<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Validates that a request parameter is a whole number inside a range.
 *
 * Accepts a JSON integer, a float with no fraction (JSON encoders write 5.0
 * for some integers) and a string of digits (query strings and form posts).
 * It rejects arrays, booleans, fractions, exponent notation in strings and
 * anything outside the range, so the value is safe to cast to int.
 */
class IsWholeNumber implements Validation
{
    use AllowsNull;

    protected int $min;
    protected int $max;
    protected bool $wrongType = false;

    public function __construct(int $min = 0, int $max = PHP_INT_MAX)
    {
        $this->min = $min;
        $this->max = $max;
    }

    /**
     * Reads a whole number out of a loosely typed value.
     *
     * @param mixed $value
     * @return int|null The number, or null when the value is not a whole number.
     */
    public static function parse($value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            // 2^53 is the last float that still counts in steps of one.
            if (!is_finite($value) || floor($value) !== $value || abs($value) > 9007199254740992) {
                return null;
            }

            return (int) $value;
        }

        if (is_string($value) && preg_match('/^-?\d{1,18}$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        $number = self::parse($request->getParam($key));
        $this->wrongType = $number === null;

        return $number !== null && $number >= $this->min && $number <= $this->max;
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        if ($this->max === PHP_INT_MAX) {
            return "$key must be a whole number of {$this->min} or more.";
        }

        return "$key must be a whole number from {$this->min} to {$this->max}.";
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['requiredType' => 'integer', 'minimumValue' => $this->min, 'maximumValue' => $this->max];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return $this->wrongType ? 'INVALID_TYPE' : 'VALUE_OUT_OF_RANGE';
    }
}
