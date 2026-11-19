<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Validations;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

class IsGreaterThan implements Validation
{
    protected int $value;

    public function __construct(int $value)
    {
        $this->value = $value;
    }

    public function isValid(string $key, Request $request): bool
    {
        return $request->getParam($key) > $this->value;
    }

    public function getErrorMessage(string $key, Request $request): string
    {
        if($request->hasParam($key)){
            $amount = $request->getParam($key);
            return "$key must be greater than $this->value. Was given " . $amount;
        }

        return "$key must be greater than $this->value, but no value was given.";
    }

    public function getContext(): array
    {
        return [
            'minimumValue' => $this->value
        ];
    }

    public function getType(): string
    {
        return 'VALUE_TOO_SMALL';
    }
}