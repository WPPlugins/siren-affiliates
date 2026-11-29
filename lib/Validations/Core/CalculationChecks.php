<?php

namespace Siren\Validations\Core;

use Siren\Core\Support\ArrayShape;

/**
 * Member checks for the calculation settings that programs and distributors
 * share: an engagement or metric type, how its score is calculated, and the
 * numbers that calculation takes.
 *
 * Each function returns failures in the shape {@see IsListOf} and
 * {@see IsMap} expect.
 */
class CalculationChecks
{
    /** Length of the calculationType columns. */
    public const CALCULATION_TYPE_LENGTH = 64;

    /** Length of the engagementType and metricType columns. */
    public const TYPE_LENGTH = 255;

    /**
     * Checks one calculation: `{calculationType, calculationArgs}`.
     *
     * Each argument is a score or a point value, so it must be a number from
     * 0 to {@see Limits::MAX_PLAIN_NUMBER}. A list or an object used to reach
     * a string cast and be stored as the word "Array".
     *
     * @param mixed $entry
     * @return array<int, array{field: string, message: string}>
     */
    public static function calculation($entry): array
    {
        if (!is_array($entry) || ($entry !== [] && ArrayShape::isList($entry))) {
            return [['field' => '', 'message' => 'must be an object with calculationType and calculationArgs']];
        }

        $failures = [];
        $type = $entry['calculationType'] ?? null;

        if (!is_string($type) || $type === '' || mb_strlen($type) > self::CALCULATION_TYPE_LENGTH) {
            $failures[] = ['field' => 'calculationType', 'message' => 'must be text of 1 to ' . self::CALCULATION_TYPE_LENGTH . ' characters'];
        }

        $args = $entry['calculationArgs'] ?? [];

        if (!is_array($args) || ($args !== [] && ArrayShape::isList($args))) {
            $failures[] = ['field' => 'calculationArgs', 'message' => 'must be an object'];

            return $failures;
        }

        foreach ($args as $name => $value) {
            $number = IsNumberInRange::parse($value);

            if ($number === null || $number < 0 || $number > Limits::MAX_PLAIN_NUMBER) {
                $failures[] = ['field' => "calculationArgs.$name", 'message' => 'must be a number from 0 to ' . Limits::MAX_PLAIN_NUMBER];
            }
        }

        return $failures;
    }

    /**
     * Checks one entry of a list of typed calculations:
     * `{type, calculationType, calculationArgs}`.
     *
     * @param mixed $entry
     * @return array<int, array{field: string, message: string}>
     */
    public static function typedCalculation($entry): array
    {
        $failures = self::calculation($entry);

        if (!is_array($entry) || ($entry !== [] && ArrayShape::isList($entry))) {
            return $failures;
        }

        $type = $entry['type'] ?? null;

        if (!is_string($type) || $type === '' || mb_strlen($type) > self::TYPE_LENGTH) {
            array_unshift($failures, ['field' => 'type', 'message' => 'must be text of 1 to ' . self::TYPE_LENGTH . ' characters']);
        }

        return $failures;
    }
}
