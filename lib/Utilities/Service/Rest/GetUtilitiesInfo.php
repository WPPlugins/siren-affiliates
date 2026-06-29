<?php

namespace Siren\Utilities\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Utilities\Core\Models\UtilitiesInfoSection;
use Siren\Utilities\Service\Factories\UtilitiesInfoFactory;
use Siren\Utilities\Service\Providers\UtilitiesServiceConfigurationProvider;
use Siren\Utilities\Core\Models\UtilitiesAccess;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;

/**
 * GET /utilities/info. Returns an aggregated utilities-info payload built from
 * every registered {@see \Siren\Utilities\Core\Interfaces\UtilitiesInfoContributor}.
 *
 * Read-only. Gated by the same Program-read capability the other admin
 * diagnostic screens use. Utilities info can include install-shape details
 * and active-plugin lists that aren't appropriate for anonymous access.
 */
class GetUtilitiesInfo implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use WithEndpointBase;

    public function __construct(
        protected Response                              $response,
        UtilitiesServiceConfigurationProvider $endpointBaseConfigProvider,
        protected UtilitiesInfoFactory                      $factory,
        AuthPolicyEvaluatorService                      $authPolicyEvaluatorService,
        CurrentContextResolverStrategy                  $currentContextResolverStrategy,
        protected ResponseNormalizerInterceptor         $responseNormalizerInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->endpointBaseConfigProvider = $endpointBaseConfigProvider;
    }

    public function getResponse(Request $request): Response
    {
        $info = $this->factory->make();

        return $this->response->setJson([
            'success' => true,
            'generatedAt' => $info->generatedAt,
            'sections' => array_map(
                fn (UtilitiesInfoSection $section) => [
                    'key' => $section->key,
                    'label' => $section->label,
                    'rows' => $section->rows,
                ],
                $info->sections,
            ),
        ])->setStatus(200);
    }

    protected function getEndpointTail(): string
    {
        return '/info';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, UtilitiesAccess::class),
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
