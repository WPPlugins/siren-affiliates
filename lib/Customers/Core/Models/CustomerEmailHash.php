<?php

namespace Siren\Customers\Core\Models;

/**
 * A customer's email as Siren keeps it: the keyed hash, and the id of the
 * key that made it. The email itself is never kept.
 */
final class CustomerEmailHash
{
    public function __construct(
        private readonly string $hash,
        private readonly string $keyId
    ) {
    }

    public function getHash(): string
    {
        return $this->hash;
    }

    public function getKeyId(): string
    {
        return $this->keyId;
    }
}
