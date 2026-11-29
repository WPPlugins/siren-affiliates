<?php

namespace Siren\Validations\Core;

use Siren\Core\Support\ArrayShape;

/**
 * Names the type of a rejected value for a validation message.
 *
 * A message never echoes the value itself. An array or an object cannot be
 * cast to a string without a PHP warning, and a 20,000 character string does
 * not belong in an error body.
 */
class ValueDescriber
{
    /**
     * @param mixed $value
     */
    public static function describe($value): string
    {
        if ($value === null) {
            return 'no value';
        }

        if (is_bool($value)) {
            return 'a boolean';
        }

        if (is_int($value) || is_float($value)) {
            return 'a number';
        }

        if (is_string($value)) {
            return 'text';
        }

        if (is_array($value)) {
            return ArrayShape::isList($value) ? 'a list' : 'an object';
        }

        return 'an unsupported value';
    }
}
