<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Validations;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Vendor\PHPNomad\Rest\Traits\WithProvidedErrorMessage;
use Siren\Vendor\PHPNomad\Utils\Helpers\Str;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

class IsAny implements Validation
{
    use WithProvidedErrorMessage;
    protected array $validItems;

    /**
     * @param BasicTypes::* $type
     * @param null|callable|string $errorMessage
     */
    public function __construct($validItems, $errorMessage = null)
    {
        $this->validItems = $validItems;
        $this->errorMessage = $errorMessage;
    }

    public function isValid(string $key, Request $request): bool
    {
        return in_array($request->getParam($key), $this->validItems);
    }

    protected function getDefaultErrorMessage(string $key, Request $request): string
    {
        $param = $request->getParam($key);
        $enumeration = Str::enumerate($this->validItems, 'or', 'either');
        //TODO: Translate this.
        if(null === $param){
            return "$key must be $enumeration, but no value was given";
        }

        return "$key must be $enumeration, but was given $param";
    }

    public function getContext(): array
    {
        return [
            'validValues' => $this->validItems
        ];
    }

    public function getType(): string
    {
        return 'REQUIRES_ANY';
    }
}