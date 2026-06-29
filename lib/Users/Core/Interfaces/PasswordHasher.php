<?php

namespace Siren\Users\Core\Interfaces;

interface PasswordHasher
{
    /**
     * Hashes a plaintext password.
     */
    public function hash(string $password): string;

    /**
     * Verifies a plaintext password against a hash.
     */
    public function verify(string $password, string $hash): bool;
}
