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
use Siren\Organizations\Core\Models\Org;
use Siren\Utilities\Core\Models\AdminNotice;
use Siren\Utilities\Core\Services\AdminNoticeService;
use Siren\Utilities\Service\Providers\UtilitiesServiceConfigurationProvider;

/**
 * GET /utilities/notices. The notices every admin screen shows, such as
 * programs an upgrade found that need a look.
 *
 * Admins only: on Siren Cloud, updating the org is an admin's action.
 * WordPress prints the same notices server side.
 */
class GetAdminNotices implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use WithEndpointBase;

    public function __construct(
        protected Response $response,
        UtilitiesServiceConfigurationProvider $endpointBaseConfigProvider,
        protected AdminNoticeService $notices,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolverStrategy,
        protected ResponseNormalizerInterceptor $responseNormalizerInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->endpointBaseConfigProvider = $endpointBaseConfigProvider;
    }

    public function getResponse(Request $request): Response
    {
        return $this->response->setJson([
            'success' => true,
            'notices' => array_map(fn(AdminNotice $notice) => $notice->toArray(), $this->notices->collect()),
        ])->setStatus(200);
    }

    protected function getEndpointTail(): string
    {
        return '/notices';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Org::class),
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
