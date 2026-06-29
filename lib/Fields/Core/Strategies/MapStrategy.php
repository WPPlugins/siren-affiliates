<?php

namespace Siren\Fields\Core\Strategies;

use stdClass;
use Siren\Fields\Core\Interfaces\FieldStrategy;

/**
 * Renders a map (associative array) as a JSON object. Forces empty values
 * to `stdClass` so `json_encode` emits `{}` instead of `[]`, resolving the
 * empty-map-vs-list ambiguity PHP can't disambiguate on its own.
 */
class MapStrategy implements FieldStrategy
{
    /**
     * @return array<string, mixed>|stdClass
     */
    public function render(mixed $value): array|stdClass
    {
        if (!is_array($value) || $value === []) {
            return new stdClass();
        }

        return $value;
    }
}
