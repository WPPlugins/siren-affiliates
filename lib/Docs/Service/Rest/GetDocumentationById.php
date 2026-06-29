<?php

namespace Siren\Docs\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Programs\Core\Models\Program;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Docs\Core\Models\Documentation;
use Siren\Docs\Service\Exceptions\DocumentationFetchException;
use Siren\Docs\Service\Exceptions\DocumentationNotFoundException;
use Siren\Docs\Service\Providers\DocsServiceConfigurationProvider;
use Siren\Docs\Service\Services\DocumentationFetchService;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving documentation by slug.
 *
 * Endpoint: GET /docs/{slug}
 *
 * Fetches documentation from the external Astro content API at sirenaffiliates.com,
 * which returns markdown content directly.
 *
 * Response format:
 * {
 *   "slug": "general/what-is-a-collaborator",
 *   "title": "What is a Collaborator?",
 *   "markdown": "...",
 *   "excerpt": "...",
 *   "updatedAt": "2025-01-23T23:38:33"
 * }
 *
 * Requires authenticated user.
 *
 * @see \Siren\Docs\Service\Services\DocumentationFetchService
 */
class GetDocumentationById implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected DocsServiceConfigurationProvider $config;
    protected DocumentationFetchService $fetchService;
    protected LoggerStrategy $logger;
    protected AuthPolicyEvaluatorService $authPolicyEvaluatorService;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response $response,
        DocsServiceConfigurationProvider $config,
        DocumentationFetchService $fetchService,
        LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->response = $response;
        $this->config = $config;
        $this->fetchService = $fetchService;
        $this->logger = $logger;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * @inheritDoc
     */
    public function getResponse(Request $request): Response
    {
        try {
            $slug = (string) $request->getParam('slug');
            $documentation = $this->fetchService->getBySlug($slug);

            $this->response->setJson($documentation->toArray())->setStatus(200);
        } catch (DocumentationNotFoundException $e) {
            $this->response->setError('Documentation not found.', 404);
        } catch (DocumentationFetchException $e) {
            $this->logger->logException($e);
            $this->response->setError('Failed to fetch documentation.', 502);
        }

        return $this->response;
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Get;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase();
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            // Use Program::class for auth - any admin who can read programs can read docs
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Program::class),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        return [
            'slug' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::String)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
