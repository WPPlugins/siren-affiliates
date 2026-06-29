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
use Siren\Utilities\Core\Models\StatusSection;
use Siren\Utilities\Service\Providers\UtilitiesServiceConfigurationProvider;
use Siren\Utilities\Service\Services\StatusReportService;
use Siren\Utilities\Core\Models\UtilitiesAccess;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;

/**
 * GET /utilities/status. Aggregated status report for the Status & Repair tab.
 *
 * Sections come from every registered {@see \Siren\Utilities\Core\Interfaces\StatusContributor}:
 * database tables, registries, platform integrations, etc. The UI renders each
 * section as a card with status-chipped rows and (where present) a repair
 * button wired to {@see \Siren\Utilities\Service\Rest\RunRepair}.
 */
class GetUtilitiesStatus implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use WithEndpointBase;

    public function __construct(
        protected Response                              $response,
        UtilitiesServiceConfigurationProvider $endpointBaseConfigProvider,
        protected StatusReportService                   $service,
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
        $report = $this->service->collect();

        return $this->response->setJson([
            'success' => true,
            'generatedAt' => $report->generatedAt,
            'sections' => array_map(
                fn (StatusSection $section) => [
                    'key' => $section->key,
                    'label' => $section->label,
                    'rows' => $section->rows,
                ],
                $report->sections,
            ),
        ])->setStatus(200);
    }

    protected function getEndpointTail(): string
    {
        return '/status';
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
