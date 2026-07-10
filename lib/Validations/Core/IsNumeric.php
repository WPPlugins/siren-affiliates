<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Validates that a request parameter is numeric (integer or float).
 *
 * Accepts any value that passes PHP's is_numeric() — e.g. 100, 99.99, "100", "99.99".
 * Use this in place of IsType(BasicTypes::Integer) or IsType(BasicTypes::Float) when
 * you need to accept both whole and decimal numbers (e.g. monetary totals).
 */
class IsNumeric implements Validation
{
    public function isValid(string $key, Request $request): bool
    {
        return is_numeric($request->getParam($key));
    }

    public function getErrorMessage(string $key, Request $request): string
    {
        $value = $request->getParam($key);

        if ($value === null) {
            return "$key must be a numeric value, but no value was given";
        }

        return "$key must be a numeric value, got " . gettype($value);
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['requiredType' => 'numeric'];
    }

    public function getType(): string
    {
        return 'INVALID_TYPE';
    }
}
