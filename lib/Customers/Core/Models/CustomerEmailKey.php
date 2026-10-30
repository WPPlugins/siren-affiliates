<?php

namespace Siren\Customers\Core\Models;

use InvalidArgumentException;

/**
 * One of the keys a store's customer emails are hashed under.
 *
 * The secret never leaves this object: it hashes, and nothing reads it back.
 * It never prints, dumps or serializes, so a log line, an exception or a
 * debug dump that holds the key shows only its id.
 */
final class CustomerEmailKey
{
    /** How many random bytes a new secret has. */
    public const SECRET_BYTES = 32;

    public function __construct(
        private readonly string $id,
        #[\SensitiveParameter]
        private readonly string $secret
    ) {
        if (preg_match('/^[a-z0-9]{1,32}\z/', $this->id) !== 1) {
            throw new InvalidArgumentException('A customer email key id is up to 32 lower-case letters and digits.');
        }

        if (strlen($this->secret) < 16) {
            throw new InvalidArgumentException('A customer email key is too short.');
        }
    }

    public function getId(): string
    {
        return $this->id;
    }

    /**
     * The keyed hash of a value that is already normalized.
     */
    public function hash(string $normalized): string
    {
        return hash_hmac('sha256', $normalized, $this->secret);
    }

    /**
     * @return array{id: string}
     */
    public function __debugInfo(): array
    {
        return ['id' => $this->id];
    }

    public function __toString(): string
    {
        return $this->id;
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new \LogicException('A customer email key is never serialized.');
    }
}
