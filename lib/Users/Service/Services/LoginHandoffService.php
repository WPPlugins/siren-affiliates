<?php

namespace Siren\Users\Service\Services;

use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Interfaces\JwtStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Users\Core\Interfaces\LoginHandoffConfigProvider;
use Siren\Users\Core\Interfaces\LoginHandoffIdentityAuthority;
use Siren\Users\Service\Exceptions\InvalidCredentialsException;
use Siren\Users\Service\Exceptions\LoginHandoffRejectedException;
use Siren\Users\Service\Exceptions\SignInRefusedException;

/**
 * Keeps a person signed in across the Siren website and the app.
 *
 * Neither side holds an identity authority cookie in the browser, since both
 * drive Zitadel's Session API from their servers. So they vouch for each
 * other instead, with short lived tokens carried over top-level redirects.
 * Both are HS256 JWTs signed with a secret only the website and the app hold
 * ({@see LoginHandoffConfigProvider}).
 *
 * Website to app ({@see confirm()}): the website mints a token for a person
 * signed in there, naming their Zitadel account (`sub`), when they last
 * proved a credential (`auth_time`) and, when it has one, its Zitadel
 * session (`sid`). The app accepts it once (`jti`), within
 * {@see MAX_LIFETIME} seconds, for a credential proved within
 * {@see MAX_AUTH_AGE} seconds, and only after Zitadel confirms the account is
 * active with a confirmed address and the session is still open. The sign-in
 * after that is the ordinary one, through the same {@see AuthService}
 * methods a sign-in with Google uses.
 *
 * App to website ({@see issueWebsiteToken()}): the app mints a token for a
 * person signed in here, naming the same account and its address, so the
 * website can sign them in without asking again.
 *
 * @see \Siren\Users\Service\Rest\CompleteLoginHandoff
 * @see \Siren\Users\Service\Rest\IssueWebsiteHandoff
 */
class LoginHandoffService
{
    public const ISSUER = 'siren-website';

    public const AUDIENCE = 'siren-app-login';

    public const WEBSITE_ISSUER = 'siren-app';

    public const WEBSITE_AUDIENCE = 'siren-website-login';

    /** The longest a handoff token may live, in seconds. */
    public const MAX_LIFETIME = 120;

    /** How long ago the person may have last proved a credential, in seconds (30 days). */
    public const MAX_AUTH_AGE = 2592000;

    /** How far a time may sit in the future, for clock differences. */
    protected const CLOCK_SKEW = 30;

    /** How long a spent token id is remembered, in seconds. Longer than any token lives. */
    protected const SPENT_FOR = 300;

    /** The single use token kind a spent handoff is recorded under. */
    protected const SPENT_KIND = 'login-handoff';

    public function __construct(
        protected JwtStrategy $jwtStrategy,
        protected LoginHandoffConfigProvider $config,
        protected LoginHandoffIdentityAuthority $authority,
        protected AuthService $authService,
        protected SingleUseTokens $spent
    ) {
    }

    /**
     * Whether this deployment takes part in handoffs. False unless both the
     * shared secret and the website's address are set.
     */
    public function isEnabled(): bool
    {
        return $this->config->getSecret() !== '' && $this->config->getWebsiteUrl() !== '';
    }

    /**
     * Checks a handoff token from the website and returns the account's email
     * address. The token is spent on success.
     *
     * @param string $token The handoff token from the website.
     * @return string The confirmed email address of the account.
     * @throws LoginHandoffRejectedException When the token proves nothing or was already used.
     * @throws SignInRefusedException When handoffs are off or Zitadel could not be asked.
     * @throws DatastoreErrorException When the spend cannot be recorded.
     */
    public function confirm(string $token): string
    {
        $claims = $this->decode($token, self::ISSUER, self::AUDIENCE);
        $now = time();

        $authTime = $claims['auth_time'] ?? null;
        if (!is_int($authTime) || $authTime > $now + self::CLOCK_SKEW || $now - $authTime > self::MAX_AUTH_AGE) {
            throw new LoginHandoffRejectedException('stale-auth-time');
        }

        $userId = $claims['sub'] ?? null;
        $tokenId = $claims['jti'] ?? null;
        if (!is_string($userId) || $userId === '' || !is_string($tokenId) || $tokenId === '') {
            throw new LoginHandoffRejectedException('missing-subject');
        }

        $sessionId = $claims['sid'] ?? null;
        if ($sessionId !== null && (!is_string($sessionId) || $sessionId === '')) {
            throw new LoginHandoffRejectedException('bad-session-id');
        }

        if ($this->spent->isSpent(self::SPENT_KIND, $tokenId)) {
            throw new LoginHandoffRejectedException('replayed');
        }

        $email = $this->authority->confirmAccount($userId, $sessionId);

        // The claim. Two requests racing with one token cannot both record it.
        if (!$this->spent->spend(self::SPENT_KIND, $tokenId, $now + self::SPENT_FOR)) {
            throw new LoginHandoffRejectedException('replayed');
        }

        return $email;
    }

    /**
     * Signs in the confirmed account, the same way a sign-in through another
     * account does. Answers with the address under `email`.
     *
     * @param string $email From {@see confirm()}.
     * @param int|null $orgId The org to sign in to, when one was chosen.
     * @return array<string, mixed>
     * @throws InvalidCredentialsException When Siren has no account for the address.
     * @throws SignInRefusedException When the account or its membership cannot sign in.
     * @throws \Siren\Users\Service\Exceptions\EntitlementException When the plan check refuses.
     * @throws DatastoreErrorException
     */
    public function signIn(string $email, ?int $orgId = null): array
    {
        $session = $orgId
            ? $this->authService->loginVerifiedIdentity($email, $orgId)
            : $this->authService->authenticateVerifiedIdentity($email);

        return array_merge($session, ['email' => $email]);
    }

    /**
     * Mints the token that signs a person signed in here in to the website.
     *
     * @param string $email The signed-in person's address.
     * @return string|null The token, or null when the identity authority has no account for the address.
     * @throws SignInRefusedException When handoffs are off or Zitadel could not be asked.
     */
    public function issueWebsiteToken(string $email): ?string
    {
        if (!$this->isEnabled()) {
            throw $this->off();
        }

        $userId = $this->authority->findAccountId($email);
        if ($userId === null) {
            return null;
        }

        $now = time();

        return $this->jwtStrategy->encode([
            'iss' => self::WEBSITE_ISSUER,
            'aud' => self::WEBSITE_AUDIENCE,
            'sub' => $userId,
            'email' => trim($email),
            'iat' => $now,
            'exp' => $now + self::MAX_LIFETIME,
            'jti' => bin2hex(random_bytes(16)),
        ], $this->config->getSecret());
    }

    /**
     * Checks a token's signature, issuer, audience and lifetime.
     *
     * @return array<string, mixed> The claims.
     * @throws LoginHandoffRejectedException
     * @throws SignInRefusedException When handoffs are off.
     */
    protected function decode(string $token, string $issuer, string $audience): array
    {
        if (!$this->isEnabled()) {
            throw $this->off();
        }

        try {
            $claims = $this->jwtStrategy->decode($token, $this->config->getSecret());
        } catch (JwtException $e) {
            throw new LoginHandoffRejectedException('bad-signature');
        }

        if (($claims['iss'] ?? null) !== $issuer) {
            throw new LoginHandoffRejectedException('wrong-issuer');
        }

        $tokenAudience = $claims['aud'] ?? null;
        if (!($tokenAudience === $audience || (is_array($tokenAudience) && in_array($audience, $tokenAudience, true)))) {
            throw new LoginHandoffRejectedException('wrong-audience');
        }

        $now = time();
        $issuedAt = $claims['iat'] ?? null;
        $expires = $claims['exp'] ?? null;
        if (!is_int($issuedAt) || !is_int($expires)) {
            throw new LoginHandoffRejectedException('missing-times');
        }
        if ($expires <= $now) {
            throw new LoginHandoffRejectedException('expired');
        }
        if ($issuedAt > $now + self::CLOCK_SKEW || $expires - $issuedAt > self::MAX_LIFETIME || $expires > $now + self::MAX_LIFETIME + self::CLOCK_SKEW) {
            throw new LoginHandoffRejectedException('lifetime-too-long');
        }

        return $claims;
    }

    protected function off(): SignInRefusedException
    {
        return new SignInRefusedException(
            'Sign-in is unavailable right now. Please try again shortly.',
            SignInRefusedException::REASON_PROVIDER_UNAVAILABLE
        );
    }
}
