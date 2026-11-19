<?php

namespace Siren\OAuth\Core\Services;

use Siren\OAuth\Core\Datastores\OAuthClient\Interfaces\OAuthClientDatastore;
use Siren\OAuth\Core\Datastores\OAuthAuthorizationCode\Interfaces\OAuthAuthorizationCodeDatastore;
use Siren\OAuth\Core\Datastores\OAuthRefreshToken\Interfaces\OAuthRefreshTokenDatastore;
use Siren\OAuth\Core\Datastores\OAuthDeviceCode\Interfaces\OAuthDeviceCodeDatastore as OAuthDeviceCodeDatastoreInterface;
use Siren\OAuth\Core\Exceptions\OAuthException;
use Siren\OAuth\Core\Interfaces\RefreshTokenReissueClaim;
use Siren\OAuth\Core\Models\OAuthRefreshToken;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\OAuth\Core\Interfaces\GrantApprovalListener;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;

class OAuthService
{
    protected const REFRESH_TOKEN_LIFETIME_SECONDS = 7_776_000; // 90 days

    /**
     * How long after a refresh token rotates a repeat of it is answered with
     * the pair the rotation issued, instead of revoking its family.
     *
     * A connected WordPress site can refresh from two requests at once, and
     * both present the same token. They reach Cloud within a few seconds of
     * each other, but the site waits up to 15 seconds for an answer, so the
     * slower one can arrive up to that much later. Thirty seconds covers that
     * with room to spare, and keeps short the time in which a stolen token
     * replayed right behind the site is answered rather than caught.
     */
    public const REFRESH_REUSE_GRACE_SECONDS = 30;

    protected OAuthClientDatastore $clientDatastore;
    protected OAuthAuthorizationCodeDatastore $codeDatastore;
    protected OAuthRefreshTokenDatastore $refreshTokenDatastore;
    protected OAuthJwtService $jwtService;
    protected OAuthDeviceCodeDatastoreInterface $deviceCodeDatastore;
    protected ScopeService $scopes;
    protected string $deviceVerificationUri;
    protected ?ClientRevocationService $revocations;
    protected ?LoggerStrategy $logger;
    protected ?RefreshTokenReissueClaim $reissueClaim;
    protected ?GrantApprovalListener $approvals;

    public function __construct(
        OAuthClientDatastore            $clientDatastore,
        OAuthAuthorizationCodeDatastore $codeDatastore,
        OAuthRefreshTokenDatastore      $refreshTokenDatastore,
        OAuthJwtService                 $jwtService,
        OAuthDeviceCodeDatastoreInterface $deviceCodeDatastore,
        ScopeService                    $scopes,
        string                          $deviceVerificationUri = '',
        ?ClientRevocationService        $revocations = null,
        ?LoggerStrategy                 $logger = null,
        ?RefreshTokenReissueClaim       $reissueClaim = null,
        ?GrantApprovalListener          $approvals = null
    ) {
        $this->revocations = $revocations;
        $this->logger = $logger;
        $this->reissueClaim = $reissueClaim;
        $this->approvals = $approvals;
        $this->clientDatastore = $clientDatastore;
        $this->codeDatastore = $codeDatastore;
        $this->refreshTokenDatastore = $refreshTokenDatastore;
        $this->jwtService = $jwtService;
        $this->deviceCodeDatastore = $deviceCodeDatastore;
        $this->scopes = $scopes;
        $this->deviceVerificationUri = $deviceVerificationUri;
    }

    /**
     * Register a new OAuth client (RFC 7591 Dynamic Client Registration).
     *
     * @param string[] $redirectUris
     * @param string[] $grantTypes
     * @param string[] $scopes
     * @param string|null $softwareId The RFC 7591 `software_id` to store on the client, such as `siren-medusa`, already checked against {@see \Siren\OAuth\Core\Enums\ConnectorSoftware}. Null stores none, as every WordPress connector registers. A stored value is echoed back as `software_id`, and a client with none gets no such key.
     * @return array{client_id: string, client_name: string, redirect_uris: string[], grant_types: string[], token_endpoint_auth_method: string, scope: string, software_id?: string}
     */
    public function registerClient(
        string  $name,
        array   $redirectUris = [],
        array   $grantTypes = ['authorization_code', 'refresh_token'],
        string  $authMethod = 'none',
        array   $scopes = [],
        ?string $softwareId = null
    ): array {
        $clientId = $this->generateUuid();

        // A client that names no scope gets the defaults. Explicit scopes
        // and the full `*` are left out, so it holds them only by name.
        if (empty($scopes)) {
            $scopes = $this->scopes->getDefaultScopes();
        }

        $model = $this->clientDatastore->create([
            'clientId' => $clientId,
            'clientSecretHash' => null,
            'clientName' => $name,
            'redirectUris' => json_encode($redirectUris),
            'grantTypes' => json_encode($grantTypes),
            'tokenEndpointAuthMethod' => $authMethod,
            'scopes' => json_encode($scopes),
            'status' => 'active',
            'softwareId' => $softwareId,
        ]);

        $registered = [
            'client_id' => $clientId,
            'client_name' => $name,
            'redirect_uris' => $redirectUris,
            'grant_types' => $grantTypes,
            'token_endpoint_auth_method' => $authMethod,
            'scope' => implode(' ', $scopes),
        ];

        if ($softwareId !== null) {
            $registered['software_id'] = $softwareId;
        }

        return $registered;
    }

    /**
     * Create an authorization code for the given client.
     *
     * @param string[] $scopes
     * @param int|null $orgId The organization the consenting admin authorized — every token minted from this code is scoped to it.
     * @return string The plaintext authorization code
     */
    public function createAuthorizationCode(
        string  $clientId,
        string  $redirectUri,
        array   $scopes,
        string  $codeChallenge,
        string  $codeChallengeMethod,
        ?string $resourceUri = null,
        ?int    $orgId = null
    ): string {
        try {
            $client = $this->clientDatastore->findByClientId($clientId);
        } catch (RecordNotFoundException $e) {
            throw new OAuthException('invalid_client', 'Unknown client_id.');
        }

        if (!$client->isActive()) {
            throw new OAuthException('invalid_client', 'Client is not active.');
        }

        // Validate redirect_uri against client's registered URIs (OAuth 2.1 §4.1.2)
        $registeredUris = $client->getRedirectUrisArray();
        if (!empty($registeredUris)) {
            if (!in_array($redirectUri, $registeredUris, true)) {
                throw new OAuthException('invalid_request', 'redirect_uri does not match any registered redirect URI for this client.');
            }
        } elseif (!empty($redirectUri)) {
            throw new OAuthException('invalid_request', 'redirect_uri provided but this client has no registered redirect URIs.');
        }

        if ($codeChallengeMethod !== 'S256') {
            throw new OAuthException('invalid_request', 'Only S256 code_challenge_method is supported.');
        }

        $code = bin2hex(random_bytes(32));
        $codeHash = hash('sha256', $code);

        // Grant only the requested scopes the client's registration allows.
        // The consent screen shows the same list (GetAuthorizationContext).
        $scopes = $this->scopes->grantable($scopes, $client->getScopesArray());
        if (empty($scopes)) {
            throw new OAuthException('invalid_scope', 'None of the requested scopes are allowed for this client.');
        }

        $expiresAt = new \DateTime('+60 seconds');

        $this->codeDatastore->create([
            'codeHash' => $codeHash,
            'clientId' => $clientId,
            'redirectUri' => $redirectUri,
            'scopes' => json_encode($scopes),
            'codeChallenge' => $codeChallenge,
            'codeChallengeMethod' => $codeChallengeMethod,
            'resourceUri' => $resourceUri,
            'expiresAt' => $expiresAt->format('Y-m-d H:i:s'),
            'used' => 0,
            'orgId' => $orgId,
        ]);

        return $code;
    }

    /**
     * Exchange an authorization code + PKCE verifier for an access token
     * and the first refresh token of the grant.
     *
     * @return array{access_token: string, token_type: string, expires_in: int, scope: string, refresh_token: string}
     */
    public function exchangeCodeForToken(
        string $code,
        string $clientId,
        string $redirectUri,
        string $codeVerifier
    ): array {
        $codeHash = hash('sha256', $code);

        try {
            $authCode = $this->codeDatastore->findByCodeHash($codeHash);
        } catch (RecordNotFoundException $e) {
            throw new OAuthException('invalid_grant', 'Invalid authorization code.');
        }

        if ($authCode->isUsed()) {
            throw new OAuthException('invalid_grant', 'Authorization code has already been used.');
        }

        if ($authCode->isExpired()) {
            throw new OAuthException('invalid_grant', 'Authorization code has expired.');
        }

        if ($authCode->getClientId() !== $clientId) {
            throw new OAuthException('invalid_grant', 'Client ID mismatch.');
        }

        if ($authCode->getRedirectUri() !== $redirectUri) {
            throw new OAuthException('invalid_grant', 'Redirect URI mismatch.');
        }

        // Mark as used
        $this->codeDatastore->update($authCode->getId(), ['used' => 1]);

        // Verify PKCE (S256 only)
        $expectedChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
        if (!hash_equals($authCode->getCodeChallenge(), $expectedChallenge)) {
            throw new OAuthException('invalid_grant', 'PKCE verification failed.');
        }

        $scopes = $authCode->getScopesArray();
        $resourceUri = $authCode->getResourceUri();
        $orgId = $authCode->getOrgId();

        // An admin of this org just approved the client, so a disconnect that
        // cut it off from the org no longer applies. Tokens minted before
        // that disconnect stay refused.
        if ($orgId !== null && $this->revocations !== null) {
            $this->revocations->reauthorize($clientId, $orgId);
        }

        // The approval is what lets a connected site migrate into the org.
        if ($orgId !== null) {
            $this->approvals?->onGrantApproved($clientId, $orgId);
        }

        $accessToken = $this->jwtService->issueAccessToken(
            $clientId,
            $scopes,
            $resourceUri,
            $orgId !== null ? ['org' => $orgId] : []
        );
        $refreshToken = $this->issueRefreshToken($clientId, $scopes, $resourceUri, $orgId);

        return [
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'expires_in' => 3600,
            'scope' => implode(' ', $scopes),
            'refresh_token' => $refreshToken,
        ];
    }

    /**
     * Revoke an OAuth client.
     */
    public function revokeClient(string $clientId): void
    {
        try {
            $client = $this->clientDatastore->findByClientId($clientId);
        } catch (RecordNotFoundException $e) {
            throw new OAuthException('invalid_client', 'Unknown client_id.');
        }

        $this->clientDatastore->update($client->getId(), [
            'status' => 'revoked',
            'dateUpdated' => (new \DateTime())->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Update a client's policy (scopes).
     *
     * @param array{scopes?: array|null} $updates
     * @param array<string, mixed> $updates
     * @return array<string, mixed>
     */
    public function updateClientPolicy(string $clientId, array $updates): array
    {
        try {
            $client = $this->clientDatastore->findByClientId($clientId);
        } catch (RecordNotFoundException $e) {
            throw new OAuthException('invalid_client', 'Unknown client_id.');
        }

        $attrs = ['dateUpdated' => (new \DateTime())->format('Y-m-d H:i:s')];

        if (array_key_exists('scopes', $updates) && is_array($updates['scopes'])) {
            $attrs['scopes'] = json_encode(array_values($updates['scopes']));
        }

        if (count($attrs) === 1) {
            // Only dateUpdated -- nothing to change
            throw new OAuthException('invalid_request', 'No valid fields to update.');
        }

        try {
            $this->clientDatastore->update($client->getId(), $attrs);
        } catch (RecordNotFoundException $e) {
            // Value unchanged -- that's fine
        }

        // Return fresh client state
        try {
            $updated = $this->clientDatastore->findByClientId($clientId);
        } catch (RecordNotFoundException $e) {
            throw new OAuthException('invalid_client', 'Client not found after update.');
        }

        return [
            'client_id' => $updated->getClientId(),
            'client_name' => $updated->getClientName(),
            'scopes' => $updated->getScopesArray(),
            'status' => $updated->getStatus(),
        ];
    }

    /**
     * Lists the ACTIVE OAuth clients (revoked ones are excluded).
     * @return \Siren\OAuth\Core\Models\OAuthClient[]
     */
    public function listClients(): array
    {
        return $this->clientDatastore->getActiveClients();
    }

    /**
     * Issue the first refresh token of a new authorization, which starts a
     * new family.
     *
     * @return string The plaintext refresh token
     * @param string[] $scopes
     */
    public function issueRefreshToken(string $clientId, array $scopes, ?string $resourceUri = null, ?int $orgId = null): string
    {
        $token = bin2hex(random_bytes(32));

        $this->refreshTokenDatastore->create($this->refreshTokenRow($token, $clientId, $scopes, $resourceUri, $orgId, $this->newFamilyId()));

        return $token;
    }

    /**
     * @param string[] $scopes
     * @return array<string, mixed>
     */
    protected function refreshTokenRow(string $token, string $clientId, array $scopes, ?string $resourceUri, ?int $orgId, string $familyId, ?int $parentId = null): array
    {
        $expiresAt = new \DateTime('+' . self::REFRESH_TOKEN_LIFETIME_SECONDS . ' seconds');

        return [
            'tokenHash' => hash('sha256', $token),
            'clientId' => $clientId,
            'scopes' => json_encode($scopes),
            'resourceUri' => $resourceUri,
            'expiresAt' => $expiresAt->format('Y-m-d H:i:s'),
            'revoked' => 0,
            'orgId' => $orgId,
            'familyId' => $familyId,
            'parentId' => $parentId,
        ];
    }

    protected function newFamilyId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Exchange a refresh token for a new access token (RFC 6749 Section 6).
     *
     * Every exchange rotates the token: it is revoked, and the answer carries
     * the next token in its family. A token that already rotated and comes
     * back means someone else holds the grant too, so the whole family is
     * revoked and the client is cut off from the org until an admin approves
     * it again ({@see answerRepeat()}).
     *
     * @param string[]|null $requestedScopes
     * @param string|null $attemptId The id a connected site sends on every try
     *        of one refresh, so its own retry isn't read as another party's copy.
     * @return array{access_token: string, token_type: string, expires_in: int, scope: string, refresh_token: string}
     * @throws OAuthException
     * @throws DatastoreErrorException
     */
    public function exchangeRefreshToken(string $refreshToken, string $clientId, ?array $requestedScopes = null, ?string $attemptId = null): array
    {
        $tokenHash = hash('sha256', $refreshToken);

        try {
            $stored = $this->refreshTokenDatastore->findByTokenHash($tokenHash);
        } catch (RecordNotFoundException $e) {
            throw new OAuthException('invalid_grant', 'Invalid refresh token.');
        }

        // An expired token is only ever refused. It can't be told apart from
        // one a site left unused for 90 days, so it is no evidence of a copy.
        if ($stored->isExpired()) {
            throw new OAuthException('invalid_grant', 'Refresh token has expired.');
        }

        if ($stored->getClientId() !== $clientId) {
            throw new OAuthException('invalid_grant', 'Client ID mismatch.');
        }

        // Every route refuses what a cut-off client would get, so it gets
        // nothing, and the site learns it has to reconnect.
        if ($this->isCutOff($stored)) {
            throw new OAuthException('invalid_grant', 'Refresh token has been revoked.');
        }

        if ($stored->isRevoked()) {
            if ($stored->wasRotated()) {
                return $this->answerRepeat($stored, $refreshToken, $attemptId);
            }

            throw new OAuthException('invalid_grant', 'Refresh token has been revoked.');
        }

        $originalScopes = $stored->getScopesArray();

        // RFC 6749 Section 6: requested scope MUST NOT include any scope not originally granted
        if ($requestedScopes !== null) {
            foreach ($requestedScopes as $scope) {
                if (!in_array($scope, $originalScopes, true)) {
                    throw new OAuthException('invalid_scope', "Scope '{$scope}' was not in the original grant.");
                }
            }
            $scopes = $requestedScopes;
        } else {
            $scopes = $originalScopes;
        }

        return $this->rotate($stored, $refreshToken, $scopes, $attemptId);
    }

    /**
     * Replaces a live refresh token with the next one in its family.
     *
     * The next token is written before the old one is marked, so a family
     * always holds a live token. It names the old one as its parent, and a
     * token has one child at most, so two requests that both read the old
     * token as live can't both rotate it. The one that loses answers with the
     * token the winner wrote, as a repeat that doesn't count against the
     * rotation's one repeat, since it read the token while it was live
     * ({@see answerWithSuccessor()}).
     *
     * @param string[] $scopes
     * @return array{access_token: string, token_type: string, expires_in: int, scope: string, refresh_token: string}
     * @throws OAuthException
     * @throws DatastoreErrorException
     */
    protected function rotate(OAuthRefreshToken $stored, string $refreshToken, array $scopes, ?string $attemptId = null): array
    {
        // A token issued before families were tracked starts one here.
        $familyId = $stored->getFamilyId() ?? $this->newFamilyId();
        $successor = $this->jwtService->successorRefreshToken($refreshToken);

        try {
            $this->refreshTokenDatastore->create($this->refreshTokenRow(
                $successor,
                $stored->getClientId(),
                $scopes,
                $stored->getResourceUri(),
                $stored->getOrgId(),
                $familyId,
                $stored->getId()
            ));
        } catch (DuplicateEntryException | DatastoreErrorException $e) {
            if (!$e instanceof DuplicateEntryException && !DuplicateKeyError::matches($e)) {
                throw $e;
            }

            // Another request rotated this token a moment ago.
            return $this->answerWithSuccessor($stored, $successor, true, false);
        }

        $this->markRotated($stored, $familyId, $attemptId === null ? null : $this->attemptHash($attemptId));

        return $this->tokenResponse($stored->getClientId(), $scopes, $stored->getResourceUri(), $stored->getOrgId(), $successor);
    }

    /**
     * Answers a refresh token that already rotated.
     *
     * Within the grace window it gets the token the rotation issued
     * ({@see answerWithSuccessor()}). A try that carries the attempt id the
     * rotating request sent is that request's own retry, after an answer that
     * never reached it, and is answered as often as it comes. Any other
     * repeat is answered once. After the window, two parties hold the grant:
     * whoever rotated it first, and whoever presents it now
     * ({@see refuseReuse()}).
     *
     * @return array{access_token: string, token_type: string, expires_in: int, scope: string, refresh_token: string}
     * @throws OAuthException
     * @throws DatastoreErrorException
     */
    protected function answerRepeat(OAuthRefreshToken $stored, string $refreshToken, ?string $attemptId = null): array
    {
        if ($stored->wasRotatedWithin(self::REFRESH_REUSE_GRACE_SECONDS)) {
            $ownRetry = $attemptId !== null
                && $stored->getAttemptHash() !== null
                && hash_equals($stored->getAttemptHash(), $this->attemptHash($attemptId));

            return $this->answerWithSuccessor($stored, $this->jwtService->successorRefreshToken($refreshToken), false, !$ownRetry);
        }

        $this->refuseReuse($stored);
    }

    /**
     * Answers a repeat of $stored with the token it rotated to.
     *
     * A counted repeat is answered once per rotation. A second one, or a
     * repeat of a token that was itself handed out twice, is reuse: a thief
     * refreshing in step with the site would otherwise share every pair. The
     * site's own retry and the loser of a race that read the token as live
     * don't count, and use nothing up.
     *
     * When the next token is gone, revoked, or isn't the one this server
     * works out, the repeat is refused and nothing else changes.
     *
     * @param bool $markParent Whether $stored may still read as live, because
     *        the request that rotated it has not marked it yet, or never will.
     * @param bool $counted Whether this repeat uses up the rotation's one repeat.
     * @return array{access_token: string, token_type: string, expires_in: int, scope: string, refresh_token: string}
     * @throws OAuthException
     * @throws DatastoreErrorException
     */
    protected function answerWithSuccessor(OAuthRefreshToken $stored, string $successor, bool $markParent, bool $counted): array
    {
        try {
            $next = $this->refreshTokenDatastore->findByTokenHash(hash('sha256', $successor));
        } catch (RecordNotFoundException $e) {
            throw new OAuthException('invalid_grant', 'Refresh token has been revoked.');
        }

        $isChild = $next->getParentId() === $stored->getId()
            && ($stored->getFamilyId() === null || $stored->getFamilyId() === $next->getFamilyId());

        if (!$isChild) {
            throw new OAuthException('invalid_grant', 'Refresh token has been revoked.');
        }

        if ($markParent) {
            $this->markRotated($stored, (string) $next->getFamilyId());
        }

        if ($counted && ($stored->wasReissued() || $next->wasReissued() || $next->wasRotated())) {
            $this->refuseReuse($stored, (string) $next->getFamilyId());
        }

        if (!$next->isLive()) {
            throw new OAuthException('invalid_grant', 'Refresh token has been revoked.');
        }

        // Two counted repeats arriving together both read the next token as
        // handed out once. The claim lets only one of them through.
        if ($counted && !$this->claimReissue($next)) {
            $this->refuseReuse($stored, (string) $next->getFamilyId());
        }

        return $this->tokenResponse($next->getClientId(), $next->getScopesArray(), $next->getResourceUri(), $next->getOrgId(), $successor);
    }

    /**
     * Two parties hold the grant. Revokes the family, and when that revoked a
     * live token, cuts the client off from the org, which refuses every
     * access token it holds there. A family that was already dead revokes
     * nothing and leaves the org alone, so a replay from an old connection
     * can't cut off the one that replaced it.
     *
     * @throws OAuthException Always.
     * @throws DatastoreErrorException
     */
    protected function refuseReuse(OAuthRefreshToken $stored, ?string $familyId = null): never
    {
        $familyId ??= $stored->getFamilyId();
        $revoked = $familyId === null ? 0 : $this->revokeFamily($familyId);
        $cutOff = $revoked > 0 && $stored->getOrgId() !== null && $this->revocations !== null;

        if ($cutOff) {
            $this->revocations->revoke($stored->getClientId(), (int) $stored->getOrgId());
        }

        $this->logger?->warning('[security] ' . json_encode([
            'timestamp' => date('c'),
            'event' => 'oauth.refresh_token.reused',
            'clientId' => $stored->getClientId(),
            'orgId' => $stored->getOrgId(),
            'familyId' => $familyId,
            'secondsSinceRotation' => time() - ($stored->getRotatedAt()?->getTimestamp() ?? time()),
            'tokensRevoked' => $revoked,
            'cutOff' => $cutOff,
        ]));

        throw new OAuthException('invalid_grant', 'Refresh token has been revoked.');
    }

    /**
     * Marks $next as handed out a second time. False when another request
     * already had.
     *
     * @throws DatastoreErrorException
     */
    protected function claimReissue(OAuthRefreshToken $next): bool
    {
        $at = new \DateTime();

        if ($this->reissueClaim !== null && !$this->reissueClaim->claim($next->getId(), $at)) {
            return false;
        }

        // Writing it through the datastore as well keeps its cached copy of
        // the token current, since the claim goes around the cache.
        try {
            $this->refreshTokenDatastore->update($next->getId(), ['reissuedAt' => $at->format('Y-m-d H:i:s')]);
        } catch (RecordNotFoundException $e) {
            // The claim already wrote this value.
        }

        return true;
    }

    protected function attemptHash(string $attemptId): string
    {
        return hash('sha256', 'siren-refresh-attempt|' . $attemptId);
    }

    /**
     * Whether the token's client is cut off from the token's org.
     *
     * @throws DatastoreErrorException
     */
    protected function isCutOff(OAuthRefreshToken $stored): bool
    {
        return $stored->getOrgId() !== null
            && $this->revocations !== null
            && $this->revocations->isRevoked($stored->getClientId(), $stored->getOrgId());
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function markRotated(OAuthRefreshToken $stored, string $familyId, ?string $attemptHash = null): void
    {
        $attributes = [
            'revoked' => 1,
            'rotatedAt' => (new \DateTime())->format('Y-m-d H:i:s'),
            'familyId' => $familyId,
        ];

        // Only the request that rotated the token names its attempt. A request
        // that lost the race leaves the winner's in place.
        if ($attemptHash !== null) {
            $attributes['attemptHash'] = $attemptHash;
        }

        // PHPNomad update() throws RecordNotFoundException when no row
        // changed, which a request that lost a race can meet.
        try {
            $this->refreshTokenDatastore->update($stored->getId(), $attributes);
        } catch (RecordNotFoundException $e) {
            // Already marked.
        }
    }

    /**
     * Revokes every live token in a family.
     *
     * @return int How many tokens it revoked.
     * @throws DatastoreErrorException
     */
    protected function revokeFamily(string $familyId): int
    {
        $revoked = 0;

        /** @var array<int, mixed> $live */
        $live = $this->refreshTokenDatastore->andWhere([
            ['column' => 'familyId', 'operator' => '=', 'value' => $familyId],
            ['column' => 'revoked', 'operator' => '=', 'value' => 0],
        ]);

        foreach ($live as $token) {
            if (!$token instanceof OAuthRefreshToken) {
                continue;
            }

            try {
                $this->refreshTokenDatastore->update($token->getId(), ['revoked' => 1]);
                $revoked++;
            } catch (RecordNotFoundException $e) {
                // Revoked by another request in the meantime.
            }
        }

        return $revoked;
    }

    /**
     * @param string[] $scopes
     * @return array{access_token: string, token_type: string, expires_in: int, scope: string, refresh_token: string}
     */
    protected function tokenResponse(string $clientId, array $scopes, ?string $resourceUri, ?int $orgId, string $refreshToken): array
    {
        $accessToken = $this->jwtService->issueAccessToken(
            $clientId,
            $scopes,
            $resourceUri,
            $orgId !== null ? ['org' => $orgId] : []
        );

        return [
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'expires_in' => 3600,
            'scope' => implode(' ', $scopes),
            'refresh_token' => $refreshToken,
        ];
    }

    /**
     * Revoke a refresh token.
     */
    public function revokeRefreshToken(string $refreshToken): void
    {
        $tokenHash = hash('sha256', $refreshToken);

        try {
            $stored = $this->refreshTokenDatastore->findByTokenHash($tokenHash);
        } catch (RecordNotFoundException $e) {
            return; // RFC 7009: invalid tokens are not an error
        }

        $this->refreshTokenDatastore->update($stored->getId(), ['revoked' => 1]);
    }

    /**
     * Initiate device authorization flow (RFC 8628).
     *
     * @return array{device_code: string, user_code: string, verification_uri: string, expires_in: int, interval: int}
     * @param string[] $scopes
     * @return array<string, mixed>
     */
    public function initiateDeviceAuthorization(string $clientId, array $scopes = []): array
    {
        try {
            $client = $this->clientDatastore->findByClientId($clientId);
        } catch (RecordNotFoundException $e) {
            throw new OAuthException('invalid_client', 'Unknown client_id.');
        }

        if (!$client->isActive()) {
            throw new OAuthException('invalid_client', 'Client is not active.');
        }

        // The same ceiling rule as the authorization code flow: the client's
        // registration caps what it may ask for, explicit scopes come only
        // by name, and a client with no registration never reaches `*`.
        $scopes = $this->scopes->grantable($scopes, $client->getScopesArray());
        if (empty($scopes)) {
            throw new OAuthException('invalid_scope', 'None of the requested scopes are allowed for this client.');
        }

        $deviceCodeRaw = bin2hex(random_bytes(32));
        $deviceCodeHash = hash('sha256', $deviceCodeRaw);
        $userCode = $this->generateUserCode();
        $expiresAt = new \DateTime('+10 minutes');
        $interval = 5;

        $verificationUri = $this->deviceVerificationUri;

        $this->deviceCodeDatastore->create([
            'deviceCodeHash' => $deviceCodeHash,
            'userCode' => $userCode,
            'clientId' => $clientId,
            'scopes' => json_encode($scopes),
            'expiresAt' => $expiresAt->format('Y-m-d H:i:s'),
            'pollingInterval' => $interval,
            'status' => 'pending',
        ]);

        return [
            'device_code' => $deviceCodeRaw,
            'user_code' => $userCode,
            'verification_uri' => $verificationUri,
            'verification_uri_complete' => $verificationUri . '?user_code=' . $userCode,
            'expires_in' => 600,
            'interval' => $interval,
        ];
    }

    /**
     * Approve or deny a device authorization request.
     *
     * @param string $userCode The user code entered by the user
     * @param string $action 'approve' or 'deny'
     */
    public function authorizeDeviceCode(string $userCode, string $action): void
    {
        try {
            $deviceCode = $this->deviceCodeDatastore->findByUserCode($userCode);
        } catch (RecordNotFoundException $e) {
            throw new OAuthException('invalid_grant', 'Invalid or expired user code.');
        }

        if ($deviceCode->isExpired()) {
            throw new OAuthException('expired_token', 'Device code has expired.');
        }

        if (!$deviceCode->isPending()) {
            throw new OAuthException('invalid_grant', 'Device code has already been used.');
        }

        $newStatus = $action === 'approve' ? 'authorized' : 'denied';
        $this->deviceCodeDatastore->update($deviceCode->getId(), ['status' => $newStatus]);
    }

    /**
     * Poll device authorization and exchange for tokens if authorized (RFC 8628 §3.5).
     *
     * @return array{access_token: string, token_type: string, expires_in: int, scope: string, refresh_token: string}
     * @throws OAuthException with error codes: authorization_pending, access_denied, expired_token, invalid_grant
     */
    public function exchangeDeviceCodeForToken(string $deviceCode, string $clientId): array
    {
        $deviceCodeHash = hash('sha256', $deviceCode);

        try {
            $record = $this->deviceCodeDatastore->findByDeviceCodeHash($deviceCodeHash);
        } catch (RecordNotFoundException $e) {
            throw new OAuthException('invalid_grant', 'Invalid device code.');
        }

        if ($record->getClientId() !== $clientId) {
            throw new OAuthException('invalid_grant', 'Client ID mismatch.');
        }

        if ($record->isExpired()) {
            throw new OAuthException('expired_token', 'Device code has expired.');
        }

        if ($record->isDenied()) {
            throw new OAuthException('access_denied', 'The user denied the device authorization request.');
        }

        if ($record->isPending()) {
            throw new OAuthException('authorization_pending', 'Authorization pending. Poll again later.', 428);
        }

        // Authorized -- issue tokens and mark as consumed
        $scopes = $record->getScopesArray();

        // Mark as expired so it can't be reused
        try {
            $this->deviceCodeDatastore->update($record->getId(), ['status' => 'expired']);
        } catch (RecordNotFoundException $e) {
            // Already consumed
        }

        $accessToken = $this->jwtService->issueAccessToken($clientId, $scopes, null);
        $refreshToken = $this->issueRefreshToken($clientId, $scopes, null);

        return [
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'expires_in' => 3600,
            'scope' => implode(' ', $scopes),
            'refresh_token' => $refreshToken,
        ];
    }

    protected function generateUserCode(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // No ambiguous chars (0/O/1/I)
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            if ($i === 4) {
                $code .= '-';
            }
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $code;
    }

    protected function generateUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);

        return sprintf(
            '%s-%s-%s-%s-%s',
            bin2hex(substr($data, 0, 4)),
            bin2hex(substr($data, 4, 2)),
            bin2hex(substr($data, 6, 2)),
            bin2hex(substr($data, 8, 2)),
            bin2hex(substr($data, 10, 6))
        );
    }
}
