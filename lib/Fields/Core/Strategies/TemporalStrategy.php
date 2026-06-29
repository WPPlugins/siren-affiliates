<?php

namespace Siren\Fields\Core\Strategies;

use DateTimeInterface;
use Siren\Fields\Core\Interfaces\FieldStrategy;

/**
 * Renders a date/time value as an ISO 8601 string. Pre-formatted strings
 * (already passed through a DateFormatterService upstream) flow through
 * unchanged; nulls stay null.
 */
class TemporalStrategy implements FieldStrategy
{
    public function render(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format(DateTimeInterface::ATOM);
        }

        return is_string($value) ? $value : null;
    }
}
