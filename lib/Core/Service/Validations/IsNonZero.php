<?php

namespace Siren\Core\Service\Validations;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Validates that a numeric value is present and not zero.
 *
 * Used for amounts that may be positive or negative but never zero — e.g. a
 * manual credit-balance adjustment.
 */
class IsNonZero implements Validation
{
    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        $value = $request->getParam($key);

        return is_numeric($value) && (float) $value !== 0.0;
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return "$key must be a non-zero number.";
    }

    /**
     * @inheritDoc
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return [];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return 'VALUE_IS_ZERO';
    }
}
