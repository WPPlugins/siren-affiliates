<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Validates that a request parameter is a finite number inside a range.
 *
 * Accepts a JSON number or a numeric string. It rejects arrays, booleans,
 * infinity, NaN and anything outside the range. Use it for amounts, rates
 * and percentages, where a fraction is allowed.
 */
class IsNumberInRange implements Validation
{
    use AllowsNull;

    protected float $min;
    protected float $max;
    protected ?int $maxDecimals;
    protected bool $wrongType = false;

    /**
     * @param int|null $maxDecimals Most decimal places accepted, or null for no limit.
     */
    public function __construct(float $min, float $max, ?int $maxDecimals = null)
    {
        $this->min = $min;
        $this->max = $max;
        $this->maxDecimals = $maxDecimals;
    }

    /**
     * Reads a finite number out of a loosely typed value.
     *
     * @param mixed $value
     * @return float|null The number, or null when the value is not a finite number.
     */
    public static function parse($value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return is_finite((float) $value) ? (float) $value : null;
        }

        if (is_string($value) && preg_match('/^-?(\d+\.?\d*|\.\d+)$/', $value) === 1) {
            $number = (float) $value;

            return is_finite($number) ? $number : null;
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

        if ($number === null || $number < $this->min || $number > $this->max) {
            return false;
        }

        if ($this->maxDecimals !== null) {
            $scaled = $number * (10 ** $this->maxDecimals);

            // A value such as 19.99 is 1998.9999999999998 once scaled, so
            // compare against the nearest whole number with a tolerance.
            if (abs($scaled - round($scaled)) > 1e-6) {
                return false;
            }
        }

        return true;
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        $message = "$key must be a number from " . self::format($this->min) . ' to ' . self::format($this->max);

        if ($this->maxDecimals !== null) {
            $message .= $this->maxDecimals === 0
                ? ' with no decimal places'
                : " with at most {$this->maxDecimals} decimal places";
        }

        return $message . '.';
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['requiredType' => 'numeric', 'minimumValue' => $this->min, 'maximumValue' => $this->max];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return $this->wrongType ? 'INVALID_TYPE' : 'VALUE_OUT_OF_RANGE';
    }

    protected static function format(float $number): string
    {
        return floor($number) === $number
            ? number_format($number, 0, '.', '')
            : rtrim(rtrim(number_format($number, 4, '.', ''), '0'), '.');
    }
}
