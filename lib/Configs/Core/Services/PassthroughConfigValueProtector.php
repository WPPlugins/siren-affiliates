<?php

namespace Siren\Configs\Core\Services;

use Siren\Configs\Core\Interfaces\ConfigValueProtector;

/**
 * Stores every setting as it is.
 *
 * Bound on WordPress, where settings live in the merchant's own database
 * next to the rest of the site's credentials.
 *
 * @see \Siren\Configs\Service\Services\EncryptingConfigValueProtector
 */
class PassthroughConfigValueProtector implements ConfigValueProtector
{
    /** @inheritDoc */
    public function protect(string $type, string $subtype, string $key, mixed $value): mixed
    {
        return $value;
    }

    /** @inheritDoc */
    public function reveal(string $type, string $subtype, string $key, mixed $stored): mixed
    {
        return $stored;
    }

    /** @inheritDoc */
    public function needsProtection(string $type, string $subtype, string $key, mixed $stored): bool
    {
        return false;
    }

    /** @inheritDoc */
    public function getSealingKeyId(string $type, string $subtype, string $key, mixed $stored): ?string
    {
        return null;
    }
}
