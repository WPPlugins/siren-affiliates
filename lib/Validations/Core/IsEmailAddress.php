<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Validates that a request parameter is one well-formed email address that
 * fits the column it is stored in.
 */
class IsEmailAddress implements Validation
{
    use AllowsNull;

    /** Longest address an SMTP path can carry (RFC 5321). */
    public const MAX_LENGTH = 254;

    protected int $max;

    public function __construct(int $max = self::MAX_LENGTH)
    {
        $this->max = min($max, self::MAX_LENGTH);
    }

    /**
     * @param mixed $value
     */
    public static function check($value, int $max = self::MAX_LENGTH): bool
    {
        return is_string($value)
            && mb_strlen($value) <= $max
            && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        return self::check($request->getParam($key), $this->max);
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return "$key must be a valid email address of {$this->max} characters or fewer.";
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['maxLength' => $this->max];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return 'INVALID_EMAIL';
    }
}
