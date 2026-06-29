<?php

namespace Siren\Fields\Core\Strategies;

use Siren\Fields\Core\Interfaces\FieldStrategy;

/**
 * Renders an ordered list. Applies `array_values` so the JSON output is a
 * sequential array even when the underlying PHP array picks up non-zero-indexed
 * keys (e.g. from filtering).
 */
class CollectionStrategy implements FieldStrategy
{
    /**
     * @return list<mixed>
     */
    public function render(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_values($value);
    }
}
