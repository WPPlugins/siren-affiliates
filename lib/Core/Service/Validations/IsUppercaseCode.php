<?php

namespace Siren\Core\Service\Validations;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Validates that a value is an uppercase identifier code: A-Z, 0-9, underscore.
 *
 * Currency codes double as e-commerce coupon codes, and platforms like
 * WooCommerce normalize coupon codes case-insensitively. Matching between the
 * two relies on strtoupper() round-trips, so codes must be exactly their own
 * uppercased form or coupon lookups silently miss.
 *
 * Nothing may follow the last character, not even a line break. MySQL's
 * case-insensitive collations compare "usd", "USD " and some accented
 * spellings equal to "USD", so a code made only of these characters is the
 * only kind whose exact comparison and the database's agree.
 */
class IsUppercaseCode implements Validation
{
    /**
     * Whether the code is made only of A-Z, 0-9 and underscores.
     */
    public static function matches(mixed $code): bool
    {
        return is_string($code) && preg_match('/^[A-Z0-9_]+\z/', $code) === 1;
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        return self::matches($request->getParam($key));
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return "$key must contain only uppercase letters, digits, and underscores.";
    }

    /**
     * @inheritDoc
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['pattern' => '^[A-Z0-9_]+$'];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return 'INVALID_CODE_FORMAT';
    }
}
