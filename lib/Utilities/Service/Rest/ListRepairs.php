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
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Utilities\Core\Models\UtilitiesAccess;
use Siren\Utilities\Core\Models\RepairActionDescription;
use Siren\Utilities\Service\Middleware\PreloadLiveRepairJobsMiddleware;
use Siren\Utilities\Service\Providers\UtilitiesServiceConfigurationProvider;
use Siren\Utilities\Service\Services\RepairActionService;
use Siren\Jobs\Service\Services\JobService;

/**
 * GET /utilities/repairs. Returns every registered repair action with its
 * arg schema and — when one exists — the jobId of a queued or running
 * job for the current tenant. The UI uses this to both render the
 * repair form and disable the "Run" button on repairs that are already
 * in flight (pointing the user at the live job instead).
 *
 * {@see PreloadLiveRepairJobsMiddleware} does the jobs-table lookup
 * ahead of the controller and stashes the id → jobId map on the
 * request. The controller just joins that map against the describe
 * list.
 */
class ListRepairs implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use WithEndpointBase;

    public function __construct(
        protected Response                              $response,
        UtilitiesServiceConfigurationProvider $endpointBaseConfigProvider,
        protected RepairActionService                   $repairs,
        protected JobService                            $jobs,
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
        /** @var array<string, string> $liveJobsBySubtype */
        $liveJobsBySubtype = $request->getParam(PreloadLiveRepairJobsMiddleware::LIVE_JOBS_PARAM) ?? [];

        return $this->response->setJson([
            'success' => true,
            'actions' => array_map(
                fn (RepairActionDescription $action) => [
                    'id' => $action->id,
                    'label' => $action->label,
                    'description' => $action->description,
                    'args' => $action->args,
                    'activeJobId' => $liveJobsBySubtype[$action->id] ?? null,
                ],
                $this->repairs->describe(),
            ),
        ])->setStatus(200);
    }

    protected function getEndpointTail(): string
    {
        return '/repairs';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, UtilitiesAccess::class),
            new PreloadLiveRepairJobsMiddleware($this->jobs),
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
