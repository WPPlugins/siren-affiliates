<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Validations;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

class IsNumeric implements Validation
{
    public function isValid(string $key, Request $request): bool
    {
        return is_numeric($request->getParam($key));
    }

    public function getErrorMessage(string $key, Request $request): string
    {
        return "The key $key must be numeric.";
    }

    public function getContext(): array
    {
        return [];
    }

    public function getType(): string
    {
        return 'REQUIRES_NUMERIC';
    }
}