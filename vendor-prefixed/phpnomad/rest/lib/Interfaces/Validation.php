<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Interfaces;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

interface Validation
{
    /**
     * Validates a given request's aspect (like headers, body, route params).
     *
     * @param string $key The key for the value to validate
     * @param Request $request
     *
     * @return bool Whether the request is valid according to this validator.
     */
    public function isValid(string $key, Request $request): bool;

    /**
     * Returns the error message associated with this validation.
     *
     * @return string The error message.
     */
    public function getErrorMessage(string $key, Request $request): string;

    public function getContext(): array;

    public function getType(): string;
}