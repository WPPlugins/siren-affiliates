<?php

namespace Siren\Fields\Core\Strategies;

use Siren\Fields\Core\Interfaces\FieldStrategy;

/**
 * Renders an ordered list. Applies `array_values` so the JSON output is a
 * sequential array even when the underlying PHP array picks up non-zero-indexed
 * keys (e.g. from filtering).
 *
 * Strategies are declared by field name and apply to every response, so a
 * field that only shares a list's name can reach this strategy. A value with
 * string keys is such a map, such as the program summary's `collaborators`
 * counts, and it passes through as it is. Re-keying it would drop its names
 * and turn `{"active": 17}` into `[17]`. A number is such a field too, such
 * as a demo's `collaborators` count, and it passes through as well.
 */
class CollectionStrategy implements FieldStrategy
{
    /**
     * @return array<array-key, mixed>|int|float
     */
    public function render(mixed $value): array|int|float
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (!is_array($value)) {
            return [];
        }

        foreach (array_keys($value) as $key) {
            if (is_string($key)) {
                return $value;
            }
        }

        return array_values($value);
    }
}
