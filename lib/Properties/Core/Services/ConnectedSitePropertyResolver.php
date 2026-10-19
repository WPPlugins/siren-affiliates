<?php

namespace Siren\Properties\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\OAuth\Core\Datastores\OAuthClient\Interfaces\OAuthClientDatastore;
use Siren\OAuth\Core\Services\ClientRevocationService;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Properties\Core\Models\Property;

/**
 * Finds the Property a connected site's OAuth client stands for.
 *
 * A connected WordPress site is a Property, and its domain identifies it. The
 * domain lives only on the OAuth client's redirect URI, so the client is
 * loaded, the site's base URL is taken from that URI, and the Property with
 * that URL in the current org is found, or created on first use.
 *
 * Event ingest and the connector's webhook routes both resolve a site through
 * here, so the Property a site ingests as is always the Property it receives
 * events for.
 *
 * The org comes from the tenant context, which the caller sets from the
 * verified access token before calling. The Property datastore is tenant
 * scoped, so a site can only ever resolve to a Property in the org that
 * authorized it.
 */
class ConnectedSitePropertyResolver
{
    public function __construct(
        protected OAuthClientDatastore $oauthClients,
        protected PropertyService $properties,
        protected ?ClientRevocationService $revocations = null,
        protected ?TenantContextProvider $tenant = null
    ) {
    }

    /**
     * The Property for an OAuth client, or null when the client is unknown,
     * no longer active, cut off from the current org, registered for full
     * access, or names no usable site address.
     *
     * @throws DatastoreErrorException
     */
    public function resolveForClient(string $clientId): ?Property
    {
        if ($this->isCutOffFromCurrentOrg($clientId)) {
            return null;
        }

        if ($clientId === '') {
            return null;
        }

        try {
            $client = $this->oauthClients->findByClientId($clientId);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        // A revoked client no longer stands for a connected site.
        if (!$client->isActive()) {
            return null;
        }

        // An operator registered this client for full access, for one of
        // Siren's own apps. It never stands for a connected site.
        if (in_array('*', $client->getScopesArray(), true)) {
            return null;
        }

        $siteUrl = $this->siteBaseUrl($client->getRedirectUrisArray());

        if ($siteUrl === null) {
            return null;
        }

        $name = $client->getClientName() !== '' ? $client->getClientName() : $siteUrl;

        return $this->properties->findOrCreateBySiteUrl($siteUrl, $name);
    }

    /**
     * Whether a disconnect cut the client off from the org in the tenant
     * context. A client is shared across orgs, so its status alone can't say.
     *
     * @throws DatastoreErrorException
     */
    protected function isCutOffFromCurrentOrg(string $clientId): bool
    {
        if ($this->revocations === null || $this->tenant === null || $clientId === '') {
            return false;
        }

        try {
            $orgId = $this->tenant->getOrgId();
        } catch (\Throwable $e) {
            return false;
        }

        return $orgId > 0 && $this->revocations->isRevoked($clientId, $orgId);
    }

    /**
     * The client id in a token subject of the form `client:{id}`, or null.
     */
    public static function clientIdFromSubject(mixed $subject): ?string
    {
        if (!is_string($subject) || !str_starts_with($subject, 'client:')) {
            return null;
        }

        $clientId = substr($subject, strlen('client:'));

        return $clientId !== '' ? $clientId : null;
    }

    /**
     * A site's base URL (scheme://host[:port]) from its redirect URIs.
     *
     * A connected site's redirect URI is its REST callback, such as
     * https://example.com/wp-json/siren/v1/connect/callback. The site itself is
     * the scheme and host, which is what identifies the Property.
     *
     * Elements are JSON decoded from storage, so their type isn't guaranteed,
     * and anything that is not a string is skipped.
     *
     * @param array<int, mixed> $redirectUris
     */
    public static function siteBaseUrl(array $redirectUris): ?string
    {
        foreach ($redirectUris as $uri) {
            if (!is_string($uri) || $uri === '') {
                continue;
            }

            $parts = parse_url($uri);
            if (!isset($parts['scheme'], $parts['host'])) {
                continue;
            }

            $base = $parts['scheme'] . '://' . $parts['host'];
            if (isset($parts['port'])) {
                $base .= ':' . $parts['port'];
            }

            return $base;
        }

        return null;
    }
}
