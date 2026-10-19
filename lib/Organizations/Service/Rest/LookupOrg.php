<?php

namespace Siren\Organizations\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Service\Providers\OrgsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Users\Core\Interfaces\AuthRateLimiterFactory;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * Public endpoint to look up a site by slug.
 *
 * Returns minimal, non-sensitive site data (id, name, slug).
 * Used by the frontend to resolve a org slug to an orgId before login.
 *
 * GET /orgs/lookup?slug={slug}
 *
 * No authentication required by design — only exposes public info.
 *
 * @see \Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore::getBySlug()
 */
class LookupOrg implements Controller, HasInterceptors, HasMiddleware
{
    use WithEndpointBase;

    protected Response $response;
    protected OrgDatastore $orgs;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected AuthRateLimiterFactory $rateLimitFactory;

    public function __construct(
        OrgsServiceConfigurationProvider $config,
        Response                          $response,
        OrgDatastore                     $orgDatastore,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        AuthRateLimiterFactory $rateLimitFactory
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->response = $response;
        $this->orgs = $orgDatastore;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->rateLimitFactory = $rateLimitFactory;
    }

    /**
     * Looks up a site by slug, returning minimal public data.
     *
     * @param Request $request The HTTP request (must contain 'slug' query param).
     * @return Response JSON response with {id, name, slug} or error.
     * @throws RestException
     */
    public function getResponse(Request $request): Response
    {
        $slug = $request->getParam('slug');

        if (empty($slug) || !is_string($slug)) {
            throw new RestException('Missing required parameter: slug', [], 400);
        }

        try {
            $org = $this->orgs->getBySlug($slug);

            $this->response->setJson([
                'id' => $org->getId(),
                'name' => $org->getName(),
                'slug' => $org->getSlug(),
            ])->setStatus(200);
        } catch (RecordNotFoundException $e) {
            throw new RestException('Organization not found', [], 404);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to look up site', [], 500);
        }

        return $this->response;
    }

    /**
     * This route is public because the login page needs it before anyone has
     * signed in. It answers one exact slug at a time, so the only way to
     * discover orgs through it is to guess slugs. The limit (60 lookups a
     * minute per client address) makes guessing slow without getting in the
     * way of a login page.
     *
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->rateLimitFactory->forEndpoint('org_lookup', 60, 60),
        ];
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/lookup';
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
