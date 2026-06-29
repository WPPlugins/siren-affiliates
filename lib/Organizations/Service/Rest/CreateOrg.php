<?php

namespace Siren\Organizations\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\HashStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Events\OrgCreated;
use Siren\Organizations\Core\Models\Adapters\OrgAdapter;
use Siren\Organizations\Core\Models\Org;
use Siren\Organizations\Service\Providers\OrgsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

class CreateOrg implements Controller, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected OrgDatastore $sites;
    protected OrgAdapter $adapter;
    protected HashStrategy $hashStrategy;
    protected EventStrategy $event;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        OrgsServiceConfigurationProvider $config,
        Response                          $response,
        OrgDatastore                     $orgDatastore,
        OrgAdapter                       $adapter,
        HashStrategy                      $hashStrategy,
        EventStrategy                     $event,
        AuthPolicyEvaluatorService        $authPolicyEvaluatorService,
        CurrentContextResolverStrategy    $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->response = $response;
        $this->orgs = $orgDatastore;
        $this->adapter = $adapter;
        $this->hashStrategy = $hashStrategy;
        $this->event = $event;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Org::class),
        ];
    }

    public function getResponse(Request $request): Response
    {
        try {
            $org = $this->orgs->create([
                'name' => $request->getParam('name'),
                'slug' => $request->getParam('slug'),
                'status' => $request->getParam('status') ?? 'active',
                'apiKey' => $this->hashStrategy->generateHash(32),
                'apiSecret' => $this->hashStrategy->generateHash(64),
            ]);

            $this->event->broadcast(new OrgCreated($org));
            $this->response->setJson($this->adapter->toArray($org))->setStatus(201);
        } catch (DuplicateEntryException $e) {
            $this->response->setError('A site with that slug already exists', 409);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Failed to create site', 500);
        }

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    protected function getEndpointTail(): string
    {
        return '';
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
