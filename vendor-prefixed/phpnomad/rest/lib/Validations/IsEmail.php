<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Validations;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

class IsEmail implements Validation
{
    protected string $type;

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        return filter_var($request->getParam($key), FILTER_VALIDATE_EMAIL);
    }

    public function getErrorMessage(string $key, Request $request): string
    {
        return "$key must be a valid email address.";
    }

    public function getContext(): array
    {
        return [];
    }

    public function getType(): string
    {
        return 'INVALID_EMAIL';
    }
}