<?php

namespace Siren\Core\Service\Validations;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Validates that a value is NOT one of a set of disallowed values.
 *
 * The inverse of {@see \PHPNomad\Rest\Validations\IsAny}. Useful for reserving
 * identifiers — e.g. a custom currency code must not collide with a built-in
 * ISO currency code.
 */
class IsNotAny implements Validation
{
    /** @var array<mixed> */
    protected array $invalidItems;

    /**
     * @param array<mixed> $invalidItems The values that are not allowed.
     */
    public function __construct(array $invalidItems)
    {
        $this->invalidItems = $invalidItems;
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        return !in_array($request->getParam($key), $this->invalidItems, true);
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return "$key conflicts with a reserved value: " . (string) $request->getParam($key);
    }

    /**
     * @inheritDoc
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['reservedValues' => $this->invalidItems];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return 'RESERVED_VALUE';
    }
}
