<?php

namespace Siren\Users\Service\Services;

use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Interfaces\JwtStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\SecretProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastore;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastore;
use Siren\Users\Core\Interfaces\PasswordHasher;
use Siren\Users\Core\Models\User;
use Siren\Users\Service\Exceptions\InvalidCredentialsException;

class AuthService
{
    protected UserDatastore $userDatastore;
    protected MembershipDatastore $membershipDatastore;
    protected OrgDatastore $orgDatastore;
    protected PasswordHasher $passwordHasher;
    protected JwtStrategy $jwtStrategy;
    protected SecretProvider $secretProvider;

    /**
     * Token TTL in seconds (1 hour).
     */
    protected const TOKEN_TTL = 3600;

    /**
     * Refresh token TTL in seconds (30 days).
     */
    protected const REFRESH_TOKEN_TTL = 2592000;

    /**
     * Verification token TTL in seconds (5 minutes).
     */
    protected const VERIFICATION_TOKEN_TTL = 300;

    public function __construct(
        UserDatastore       $userDatastore,
        MembershipDatastore $membershipDatastore,
        OrgDatastore        $orgDatastore,
        PasswordHasher      $passwordHasher,
        JwtStrategy         $jwtStrategy,
        SecretProvider      $secretProvider
    ) {
        $this->userDatastore = $userDatastore;
        $this->membershipDatastore = $membershipDatastore;
        $this->orgDatastore = $orgDatastore;
        $this->passwordHasher = $passwordHasher;
        $this->jwtStrategy = $jwtStrategy;
        $this->secretProvider = $secretProvider;
    }

    /**
     * Authenticates a user by email and password, returning JWT tokens.
     *
     * Looks up the global user by email, verifies password, then looks up
     * the membership for the specified site to get the user's role.
     *
     * @param string $email
     * @param string $password
     * @param int $orgId
     * @return array{accessToken: string, refreshToken: string, user: array}
     * @throws InvalidCredentialsException
     * @throws DatastoreErrorException
     */
    public function login(string $email, string $password, int $orgId): array
    {
        try {
            $user = $this->userDatastore->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException();
        }

        if (!$this->passwordHasher->verify($password, $user->getPasswordHash())) {
            throw new InvalidCredentialsException();
        }

        if ($user->getStatus() !== 'active') {
            throw new InvalidCredentialsException('Account is not active.');
        }

        try {
            $membership = $this->membershipDatastore->getByUserAndOrg($user->getId(), $orgId);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException('No membership for this site.');
        }

        if ($membership->getStatus() !== 'active') {
            throw new InvalidCredentialsException('Membership is not active.');
        }

        return $this->buildTokenResponse($user, $orgId, $membership->getRole());
    }

    /**
     * Registers a user and creates a membership, returning JWT tokens.
     *
     * Uses a find-or-create pattern for the user: if a user with the given email
     * already exists (joining a second site), the password must match. A new
     * membership is always created for the site.
     *
     * @param string $email
     * @param string $password
     * @param int $orgId
     * @param string $role
     * @return array{accessToken: string, refreshToken: string, user: array}
     * @throws InvalidCredentialsException If existing user's password doesn't match.
     * @throws DuplicateEntryException If membership already exists for this user+site.
     * @throws DatastoreErrorException
     */
    public function register(string $email, string $password, int $orgId, string $role = 'admin'): array
    {
        try {
            $user = $this->userDatastore->getByEmail($email);
            // User exists — verify password matches (they're joining a new site)
            if (!$this->passwordHasher->verify($password, $user->getPasswordHash())) {
                throw new InvalidCredentialsException('Invalid credentials for existing account.');
            }
        } catch (RecordNotFoundException $e) {
            // New user — create
            $user = $this->userDatastore->create([
                'email' => $email,
                'passwordHash' => $this->passwordHasher->hash($password),
                'status' => 'active',
            ]);
        }

        // Create membership (DuplicateEntryException if already a member of this site)
        $membership = $this->membershipDatastore->create([
            'userId' => $user->getId(),
            'role' => $role,
            'status' => 'active',
        ]);

        return $this->buildTokenResponse($user, $orgId, $membership->getRole());
    }

    /**
     * Refreshes an access token using a valid refresh token.
     *
     * After finding the user, looks up the membership to get the current role.
     *
     * @param string $refreshToken
     * @return array{accessToken: string, refreshToken: string, user: array}
     * @throws InvalidCredentialsException
     * @throws DatastoreErrorException
     */
    public function refreshToken(string $refreshToken): array
    {
        try {
            $payload = $this->jwtStrategy->decode($refreshToken, $this->secretProvider->getSecret());
        } catch (JwtException $e) {
            throw new InvalidCredentialsException('Invalid refresh token.');
        }

        if (($payload['type'] ?? '') !== 'refresh') {
            throw new InvalidCredentialsException('Invalid token type.');
        }

        if (isset($payload['exp']) && $payload['exp'] < time()) {
            throw new InvalidCredentialsException('Refresh token has expired.');
        }

        try {
            $user = $this->userDatastore->find($payload['userId']);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException('User not found.');
        }

        if ($user->getStatus() !== 'active') {
            throw new InvalidCredentialsException('Account is not active.');
        }

        try {
            $membership = $this->membershipDatastore->getByUserAndOrg($user->getId(), $payload['orgId']);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException('Membership not found.');
        }

        return $this->buildTokenResponse($user, $payload['orgId'], $membership->getRole());
    }

    /**
     * Decodes and validates an access token, returning the payload.
     *
     * @param string $token
     * @return array
     * @throws JwtException
     */
    public function decodeAccessToken(string $token): array
    {
        $payload = $this->jwtStrategy->decode($token, $this->secretProvider->getSecret());

        if (isset($payload['exp']) && $payload['exp'] < time()) {
            throw new JwtException('Token has expired.');
        }

        if (($payload['type'] ?? '') !== 'access') {
            throw new JwtException('Invalid token type.');
        }

        return $payload;
    }

    /**
     * Decodes and validates a refresh token, returning the payload.
     *
     * @param string $token
     * @return array
     * @throws JwtException
     */
    public function decodeRefreshToken(string $token): array
    {
        $payload = $this->jwtStrategy->decode($token, $this->secretProvider->getSecret());

        if (isset($payload['exp']) && $payload['exp'] < time()) {
            throw new JwtException('Refresh token has expired.');
        }

        if (($payload['type'] ?? '') !== 'refresh') {
            throw new JwtException('Invalid token type.');
        }

        return $payload;
    }

    /**
     * Authenticates a user by email and password without requiring an org context.
     *
     * If the user has exactly one active membership, tokens are returned immediately.
     * If multiple active memberships exist, a verification token is returned instead
     * so the user can select an org via the select-org endpoint.
     *
     * @param string $email
     * @param string $password
     * @return array
     * @throws InvalidCredentialsException
     * @throws DatastoreErrorException
     *
     * @see \Siren\Users\Service\Rest\Login
     * @see \Siren\Users\Service\Rest\SelectOrg
     */
    public function authenticate(string $email, string $password): array
    {
        try {
            $user = $this->userDatastore->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException();
        }

        if (!$this->passwordHasher->verify($password, $user->getPasswordHash())) {
            throw new InvalidCredentialsException();
        }

        if ($user->getStatus() !== 'active') {
            throw new InvalidCredentialsException('Account is not active.');
        }

        $allMemberships = $this->membershipDatastore->getByUser($user->getId());

        $activeMemberships = Arr::filter($allMemberships, function ($membership) {
            return $membership->getStatus() === 'active';
        });

        if (empty($activeMemberships)) {
            throw new InvalidCredentialsException('No active memberships.');
        }

        $membershipsData = $this->buildMembershipsList($activeMemberships);

        if (count($activeMemberships) === 1) {
            $membership = reset($activeMemberships);
            $tokens = $this->buildTokenResponse($user, $membership->getOrgId(), $membership->getRole());
            $tokens['memberships'] = $membershipsData;
            return $tokens;
        }

        return [
            'verificationToken' => $this->buildVerificationToken($user),
            'user' => [
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'status' => $user->getStatus(),
            ],
            'memberships' => $membershipsData,
        ];
    }

    /**
     * Completes org selection after phase-1 authentication.
     *
     * Validates the verification token and issues access/refresh tokens
     * scoped to the selected org.
     *
     * @param string $verificationToken
     * @param int $orgId
     * @return array{accessToken: string, refreshToken: string, user: array}
     * @throws InvalidCredentialsException
     * @throws DatastoreErrorException
     *
     * @see \Siren\Users\Service\Services\AuthService::authenticate
     */
    public function selectOrg(string $verificationToken, int $orgId): array
    {
        try {
            $payload = $this->jwtStrategy->decode($verificationToken, $this->secretProvider->getSecret());
        } catch (JwtException $e) {
            throw new InvalidCredentialsException('Invalid verification token.');
        }

        if (($payload['type'] ?? '') !== 'verification') {
            throw new InvalidCredentialsException('Invalid token type.');
        }

        if (isset($payload['exp']) && $payload['exp'] < time()) {
            throw new InvalidCredentialsException('Verification token has expired.');
        }

        $userId = $payload['userId'] ?? null;
        if (!$userId) {
            throw new InvalidCredentialsException('Invalid verification token.');
        }

        return $this->resolveOrgForUser((int) $userId, $orgId);
    }

    /**
     * Switches the authenticated user to a different org.
     *
     * Verifies the user has an active membership for the target org
     * and issues new tokens scoped to it.
     *
     * @param int $userId
     * @param int $orgId
     * @return array{accessToken: string, refreshToken: string, user: array}
     * @throws InvalidCredentialsException
     * @throws DatastoreErrorException
     */
    public function switchOrg(int $userId, int $orgId): array
    {
        return $this->resolveOrgForUser($userId, $orgId);
    }

    /**
     * Gets all active memberships for a user with org details.
     *
     * @param int $userId
     * @return array
     * @throws DatastoreErrorException
     */
    public function getMembershipsForUser(int $userId): array
    {
        $allMemberships = $this->membershipDatastore->getByUser($userId);

        $activeMemberships = Arr::filter($allMemberships, function ($membership) {
            return $membership->getStatus() === 'active';
        });

        return $this->buildMembershipsList($activeMemberships);
    }

    /**
     * Looks up a user by ID and verifies they have an active membership for the given org.
     * Returns token response on success.
     *
     * @param int $userId
     * @param int $orgId
     * @return array{accessToken: string, refreshToken: string, user: array}
     * @throws InvalidCredentialsException
     * @throws DatastoreErrorException
     */
    protected function resolveOrgForUser(int $userId, int $orgId): array
    {
        try {
            $user = $this->userDatastore->find($userId);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException('User not found.');
        }

        if ($user->getStatus() !== 'active') {
            throw new InvalidCredentialsException('Account is not active.');
        }

        try {
            $membership = $this->membershipDatastore->getByUserAndOrg($userId, $orgId);
        } catch (RecordNotFoundException $e) {
            throw new InvalidCredentialsException('No membership for this organization.');
        }

        if ($membership->getStatus() !== 'active') {
            throw new InvalidCredentialsException('Membership is not active.');
        }

        return $this->buildTokenResponse($user, $orgId, $membership->getRole());
    }

    /**
     * Builds a short-lived verification token for multi-org login flow.
     *
     * @param User $user
     * @return string
     *
     * @see \Siren\Users\Service\Services\AuthService::selectOrg
     */
    protected function buildVerificationToken(User $user): string
    {
        $now = time();

        return $this->jwtStrategy->encode([
            'type' => 'verification',
            'jti' => bin2hex(random_bytes(16)),
            'userId' => $user->getId(),
            'iat' => $now,
            'exp' => $now + self::VERIFICATION_TOKEN_TTL,
        ], $this->secretProvider->getSecret());
    }

    /**
     * Builds the memberships array with org details for API responses.
     *
     * @param \Siren\Memberships\Core\Models\Membership[] $memberships
     * @return array
     */
    protected function buildMembershipsList(array $memberships): array
    {
        $result = [];

        foreach ($memberships as $membership) {
            try {
                $org = $this->orgDatastore->find($membership->getOrgId());
                $result[] = [
                    'orgId' => $org->getId(),
                    'orgName' => $org->getName(),
                    'orgSlug' => $org->getSlug(),
                    'role' => $membership->getRole(),
                ];
            } catch (RecordNotFoundException $e) {
                // Skip memberships for deleted orgs
                continue;
            }
        }

        return $result;
    }

    /**
     * Builds the token response array for a user.
     *
     * @param User $user
     * @param int $orgId
     * @param string $role The membership role for this site.
     * @return array{accessToken: string, refreshToken: string, user: array}
     */
    protected function buildTokenResponse(User $user, int $orgId, string $role): array
    {
        $now = time();

        $accessToken = $this->jwtStrategy->encode([
            'type' => 'access',
            'jti' => bin2hex(random_bytes(16)),
            'userId' => $user->getId(),
            'orgId' => $orgId,
            'role' => $role,
            'iat' => $now,
            'exp' => $now + self::TOKEN_TTL,
        ], $this->secretProvider->getSecret());

        $refreshToken = $this->jwtStrategy->encode([
            'type' => 'refresh',
            'jti' => bin2hex(random_bytes(16)),
            'userId' => $user->getId(),
            'orgId' => $orgId,
            'iat' => $now,
            'exp' => $now + self::REFRESH_TOKEN_TTL,
        ], $this->secretProvider->getSecret());

        return [
            'accessToken' => $accessToken,
            'refreshToken' => $refreshToken,
            'user' => [
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'role' => $role,
                'status' => $user->getStatus(),
            ],
        ];
    }
}
