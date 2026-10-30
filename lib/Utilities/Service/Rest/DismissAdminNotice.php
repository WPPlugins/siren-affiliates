<?php

namespace Siren\Utilities\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Organizations\Core\Models\Org;
use Siren\Utilities\Core\Services\AdminNoticeService;
use Siren\Utilities\Service\Providers\UtilitiesServiceConfigurationProvider;

/**
 * POST /utilities/notices/{id}/dismiss. Dismisses one item of a notice,
 * named by `item`, or the whole notice. Admins only.
 */
class DismissAdminNotice implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use WithEndpointBase;

    public function __construct(
        protected Response $response,
        UtilitiesServiceConfigurationProvider $endpointBaseConfigProvider,
        protected AdminNoticeService $notices,
        protected LoggerStrategy $logger,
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
        $item = $request->getParam('item');

        try {
            $dismissed = $this->notices->dismiss((string) $request->getParam('id'), is_scalar($item) ? (string) $item : null);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            $this->response->setError('The notice could not be dismissed. Please try again.', 500);

            return $this->response;
        }

        if (!$dismissed) {
            $this->response->setError('No notice with that id can be dismissed.', 404);

            return $this->response;
        }

        return $this->response->setJson(['success' => true])->setStatus(200);
    }

    protected function getEndpointTail(): string
    {
        return '/notices/(?P<id>[a-z0-9-]+)/dismiss';
    }

    public function getMethod(): string
    {
        return Method::Post;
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
