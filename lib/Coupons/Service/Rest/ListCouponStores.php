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
use Siren\Coupons\Service\Services\CouponStores;
use Throwable;

/**
 * GET /coupons/stores: the stores the member can reach that run an
 * integration providing coupons, each with those integrations, for the
 * Coupon codes screen's filters and its "Add a code the store hasn't sent".
 */
class ListCouponStores implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCouponErrors;

    public function __construct(
        protected Response $response,
        protected CouponStores $stores,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        try {
            $stores = $this->stores->list();
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $this->response->setJson(['data' => $stores])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/coupons/stores';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Alias::class)];
    }
}
