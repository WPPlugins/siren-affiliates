<?php

namespace Siren\OAuth\Service\Middleware;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\AuthenticationException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\OAuth\Core\Datastores\OAuthClient\Interfaces\OAuthClientDatastore;
use Siren\OAuth\Core\Exceptions\InvalidOAuthJwtException;
use Siren\OAuth\Core\Services\ClientRevocationService;
use Siren\OAuth\Core\Services\OAuthJwtService;
use Siren\OAuth\Core\Services\ScopeService;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;

/**
 * OAuth-bearer-only authentication for endpoints that exist solely for
 * connected sites. Unlike the ingestion door (which accepts API keys as
 * a peer credential), these surfaces demand a grant: a verified access
 * token carrying the required scope and an org claim, which becomes the
 * tenant for everything downstream.
 *
 * When the client and revocation stores are given, a token whose client is
 * no longer active, or was cut off from the token's org by a disconnect, is
 * refused, and so is any token minted before that disconnect.
 *
 * A token holding the full `*` scope, or whose client an operator registered
 * for it, is refused with 403. Those belong to Siren's own apps, which never
 * act as a connected site.
 */
class OAuthScopeMiddleware implements Middleware
{
    public function __construct(
        protected OAuthJwtService $jwt,
        protected ScopeService $scopes,
        protected TenantContextProvider $tenantContext,
        protected string $requiredScope,
        protected ?OAuthClientDatastore $clients = null,
        protected ?ClientRevocationService $revocations = null,
    ) {
    }

    /**
     * @throws AuthenticationException
     */
    public function process(Request $request): void
    {
        $authHeader = (string) ($request->getHeader('Authorization') ?? '');

        if (!str_starts_with($authHeader, 'Bearer ')) {
            throw new AuthenticationException('Missing or invalid Authorization header.', [], 401);
        }

        try {
            $payload = $this->jwt->verifyAccessToken(substr($authHeader, 7));
        } catch (InvalidOAuthJwtException $e) {
            throw new AuthenticationException('Invalid access token.', [], 401);
        }

        $granted = array_values(array_filter(explode(' ', (string) ($payload['scope'] ?? ''))));

        // A full-access token belongs to one of Siren's own apps, never to a
        // connected site.
        if ($this->scopes->holdsFullAccess($granted)) {
            throw new AuthenticationException('A full-access token cannot act as a connected site.', [], 403);
        }

        if (!$this->scopes->satisfies([$this->requiredScope], $granted)) {
            throw new AuthenticationException(\esc_html("This token is not authorized for {$this->requiredScope}."), [], 403);
        }

        $orgId = $payload['org'] ?? null;
        if (!is_numeric($orgId) || (int) $orgId <= 0) {
            throw new AuthenticationException('This token is not bound to an organization.', [], 403);
        }

        // sub is "client:{id}" — the caller's proven identity.
        $sub = (string) ($payload['sub'] ?? '');
        $clientId = str_starts_with($sub, 'client:') ? substr($sub, 7) : '';

        if ($clientId !== '') {
            $this->assertClientStanding($clientId, (int) $orgId, is_numeric($payload['iat'] ?? null) ? (int) $payload['iat'] : null);
        }

        $this->tenantContext->setOrgId((int) $orgId);
        $request->setParam('oauth_client_id', $clientId);
    }

    /**
     * @throws AuthenticationException
     */
    protected function assertClientStanding(string $clientId, int $orgId, ?int $issuedAt): void
    {
        try {
            if ($this->clients !== null) {
                try {
                    $client = $this->clients->findByClientId($clientId);
                } catch (RecordNotFoundException $e) {
                    $client = null;
                }

                if ($client === null || !$client->isActive()) {
                    throw new AuthenticationException('This site\'s connection to Siren Cloud was revoked.', [], 401);
                }

                // An operator registered this client for one of Siren's own
                // apps. It is never a connected site.
                if ($this->scopes->holdsFullAccess($client->getScopesArray())) {
                    throw new AuthenticationException('A full-access client cannot act as a connected site.', [], 403);
                }
            }

            if ($this->revocations !== null && $this->revocations->isTokenRevoked($clientId, $orgId, $issuedAt)) {
                throw new AuthenticationException('This site\'s connection to Siren Cloud was revoked.', [], 401);
            }
        } catch (DatastoreErrorException $e) {
            throw new AuthenticationException('Siren Cloud could not confirm this site\'s connection. Try again in a moment.', [], 503);
        }
    }
}
