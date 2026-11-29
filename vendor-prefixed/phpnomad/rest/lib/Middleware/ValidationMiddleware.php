<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Middleware;

use Siren\Vendor\PHPNomad\Rest\Exceptions\ValidationException;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

class ValidationMiddleware implements Middleware, HasValidations
{
    protected array $validations;

    /**
     * @param ValidationSet[]|HasValidations $validationProvider
     */
    public function __construct($validationProvider)
    {
        $this->validations = $validationProvider instanceof HasValidations ? $validationProvider->getValidations() : $validationProvider;
    }

    /**
     * Validates the request using the provided validations.
     *
     * @param HasValidations $validations
     * @param Request $request
     * @return array<string, string[]> array of failed keys with failure messages.
     */
    protected function validate(Request $request): array
    {
        $failures = [];
        foreach ($this->getValidations() as $key => $validationSet) {
            $newFailures = $validationSet->getValidationFailures($key, $request);
            if (!empty($newFailures)) {
                $failures = Arr::merge($failures, $newFailures);
            }
        }

        return $failures;
    }

    /** @inheritDoc */
    public function process(Request $request): void
    {
        $failures = $this->validate($request);

        if (!empty($failures)) {
            throw new ValidationException('Validations failed.', $failures);
        }
    }

    /** @inheritDoc */
    public function getValidations(): array
    {
        return $this->validations;
    }
}