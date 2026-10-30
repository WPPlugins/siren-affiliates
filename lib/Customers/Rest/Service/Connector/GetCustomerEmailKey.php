<?php

namespace Siren\Customers\Rest\Service\Connector;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Customers\Core\Interfaces\CustomerEmailKeys;
use Siren\Customers\Core\Interfaces\CustomerEmailKeySecrets;
use Siren\OAuth\Service\Middleware\OAuthScopeMiddlewareFactory;

/**
 * GET /connect/customer-email-key: the key a connected site hashes its
 * customers' emails under, so raw emails never leave the store.
 *
 * OAuth bearer only, with connect:records:read, as the other `/connect`
 * routes a site calls. The org comes from the verified token, so a site only
 * ever gets its own org's key. A dashboard session can't reach it: no person
 * needs the key, and only a site that hashes does.
 *
 * Answers `{"keyId": "...", "secret": "..."}`, the secret base64 encoded.
 * The response is never cached or logged.
 */
class GetCustomerEmailKey implements Controller, HasMiddleware
{
    public function __construct(
        protected Response $response,
        protected CustomerEmailKeys $keys,
        protected CustomerEmailKeySecrets $secrets,
        protected OAuthScopeMiddlewareFactory $oauthScopes
    ) {
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->oauthScopes->requiring('connect:records:read')];
    }

    public function getResponse(Request $request): Response
    {
        try {
            $key = $this->keys->current();
            $secret = $this->secrets->secretOf($key->getId());
        } catch (DatastoreErrorException $e) {
            throw new RestException('Siren Cloud could not read the organization\'s customer email key. Try again in a moment.', [], 503);
        }

        if ($secret === null) {
            throw new RestException('Siren Cloud could not read the organization\'s customer email key. Try again in a moment.', [], 503);
        }

        return $this->response
            ->setHeader('Cache-Control', 'no-store')
            ->setJson(['keyId' => $key->getId(), 'secret' => base64_encode($secret)])
            ->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/connect/customer-email-key';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }
}
