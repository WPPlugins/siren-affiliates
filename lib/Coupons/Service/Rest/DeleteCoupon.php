<?php

namespace Siren\Coupons\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Coupons\Service\Services\CouponLinkService;
use Throwable;

/**
 * DELETE /coupons/{id}: removes a Siren coupon none of whose store copies
 * came from a store, such as a code added by hand before the store sent it.
 * A coupon a store reported stays, because the store owns it.
 */
class DeleteCoupon implements Controller, HasMiddleware, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCouponErrors;

    public function __construct(
        protected Response $response,
        protected CouponLinkService $links,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $id = self::idOrNull($request->getParam('id'));

        try {
            if ($id === null) {
                return $this->response->setError('That coupon doesn\'t exist.', 404);
            }

            $this->links->remove($id);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $this->response->setJson(['deleted' => true])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/coupons/{id}';
    }

    public function getMethod(): string
    {
        return Method::Delete;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, Alias::class)];
    }
}
