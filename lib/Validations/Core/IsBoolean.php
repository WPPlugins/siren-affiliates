<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Validates that a request parameter is a true or false value.
 *
 * Accepts a JSON boolean, 0 or 1, and the strings a query string or form
 * post carries for them. The vendor boolean check passes a list, because
 * filter_var returns false for one and only null counts as a failure there.
 */
class IsBoolean implements Validation
{
    use AllowsNull;

    protected bool $emptyIsFalse;

    /**
     * @param bool $emptyIsFalse Accept an empty string as false. A setting saved as a boolean
     *        is read back from its config row as "" or "1", and an editor that loads a record
     *        and saves it again sends that string back.
     */
    public function __construct(bool $emptyIsFalse = false)
    {
        $this->emptyIsFalse = $emptyIsFalse;
    }

    /**
     * @param mixed $value
     */
    public static function parse($value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === 1 || $value === '1' || $value === 'true') {
            return true;
        }

        if ($value === 0 || $value === '0' || $value === 'false') {
            return false;
        }

        return null;
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        $value = $request->getParam($key);

        if ($this->emptyIsFalse && $value === '') {
            return true;
        }

        return self::parse($value) !== null;
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return "$key must be true or false, got " . ValueDescriber::describe($request->getParam($key)) . '.';
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['requiredType' => 'boolean'];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return 'INVALID_TYPE';
    }
}
