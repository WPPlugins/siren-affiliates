<?php

namespace Siren\OAuth\Core\Services;

use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Interfaces\JwtStrategy;
use Siren\OAuth\Core\Exceptions\InvalidOAuthJwtException;

/**
 * Issues and verifies OAuth 2.1 JWT access tokens through the platform's
 * JwtStrategy (HS256).
 *
 * The signing key is derived from the platform secret via HMAC so OAuth
 * access tokens can never be replayed against surfaces that verify with
 * the raw secret (session tokens, and vice versa). The strategy verifies
 * the signature; expiry is enforced here because the platform strategy
 * deliberately leaves claim semantics to its callers.
 */
class OAuthJwtService
{
    protected const TOKEN_LIFETIME_SECONDS = 3600; // 1 hour

    public function __construct(
        protected JwtStrategy $jwt,
        protected string $signingSecret,
        protected string $issuer,
    ) {
    }

    /**
     * Issue an OAuth JWT access token.
     *
     * @param string $clientId The OAuth client_id
     * @param string[] $scopes Scope strings
     * @param string|null $resourceUri The resource indicator (RFC 8707)
     * @param array<string, mixed> $extra Additional claims (e.g. the org the grant is scoped to)
     */
    public function issueAccessToken(string $clientId, array $scopes, ?string $resourceUri = null, array $extra = []): string
    {
        $now = time();

        $payload = [
            'iss' => $this->issuer,
            'sub' => "client:{$clientId}",
            'scope' => implode(' ', $scopes),
            'exp' => $now + self::TOKEN_LIFETIME_SECONDS,
            'iat' => $now,
            'jti' => bin2hex(random_bytes(16)),
        ];

        if ($resourceUri !== null) {
            $payload['aud'] = $resourceUri;
        }

        return $this->jwt->encode(array_merge($payload, $extra), $this->getSigningKey());
    }

    /**
     * Verify an OAuth JWT access token and return its payload.
     *
     * @return array<string, mixed>
     * @throws InvalidOAuthJwtException When the token is malformed, expired, or has an invalid signature
     */
    public function verifyAccessToken(string $jwt): array
    {
        try {
            $payload = $this->jwt->decode($jwt, $this->getSigningKey());
        } catch (JwtException $e) {
            throw new InvalidOAuthJwtException(\esc_html('Invalid JWT: ' . $e->getMessage()));
        }

        $expiresAt = $payload['exp'] ?? null;
        if (!is_numeric($expiresAt) || (int) $expiresAt < time()) {
            throw new InvalidOAuthJwtException('JWT has expired.');
        }

        return $payload;
    }

    /**
     * The refresh token that replaces $refreshToken when it rotates.
     *
     * The same token always rotates to the same successor, so a request that
     * repeats a refresh a moment after another one rotated it can be answered
     * with the token the first request issued, without Cloud keeping any
     * token value. Only a holder of the platform secret can work it out, and
     * it is keyed under its own label, so it is never a signing key.
     *
     * @return string 64 hex characters, the shape of every refresh token.
     */
    public function successorRefreshToken(string $refreshToken): string
    {
        $key = hash_hmac('sha256', 'siren-oauth-refresh-successor', $this->signingSecret, true);

        return hash_hmac('sha256', $refreshToken, $key);
    }

    /**
     * Derives the OAuth signing key from the platform secret.
     */
    protected function getSigningKey(): string
    {
        return hash_hmac('sha256', 'siren-oauth-signing-key', $this->signingSecret, true);
    }
}
