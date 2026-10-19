<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Validates that a request parameter is one of a fixed list of strings.
 *
 * The vendor IsAny check compares loosely and writes the rejected value into
 * its message, which raises "Array to string conversion" when a caller sends
 * a list. This check compares strings only and never echoes the value.
 */
class IsOneOf implements Validation
{
    use AllowsNull;

    /** @var string[] */
    protected array $allowed;

    /**
     * @param string[] $allowed
     */
    public function __construct(array $allowed)
    {
        $this->allowed = array_values(array_map('strval', $allowed));
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        $value = $request->getParam($key);

        return is_string($value) && in_array($value, $this->allowed, true);
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return "$key must be one of: " . implode(', ', $this->allowed) . '.';
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['validValues' => $this->allowed];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return 'REQUIRES_ANY';
    }
}
