<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Services;

use Siren\Vendor\PHPNomad\Auth\Exceptions\InvalidSignatureException;
use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Exceptions\TokenExpiredException;
use Siren\Vendor\PHPNomad\Auth\Interfaces\JwtStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\SecretProvider;

class JwtService
{
    protected SecretProvider $secretProvider;
    protected JwtStrategy $jwtStrategy;

    public function __construct(JwtStrategy $jwtStrategy, SecretProvider $secretProvider)
    {
        $this->jwtStrategy = $jwtStrategy;
        $this->secretProvider = $secretProvider;
    }

    public function encodeJwt(array $payload): string
    {
        return $this->jwtStrategy->encode($payload, $this->secretProvider->getSecret());
    }

    /**
     * @param string $jwt
     * @return array
     * @throws JwtException
     * @throws TokenExpiredException
     * @throws InvalidSignatureException
     */
    public function decodeJwt(string $jwt): array
    {
        return $this->jwtStrategy->decode($jwt, $this->secretProvider->getSecret());
    }
}