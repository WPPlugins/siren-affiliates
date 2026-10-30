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
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Service\Services\CouponLinkService;
use Siren\Coupons\Service\Services\CouponListService;
use Siren\Coupons\Service\Services\CouponPresenter;
use Siren\Coupons\Service\Services\CouponStores;
use Throwable;

/**
 * POST /coupons: "Add a code the store hasn't sent". For a code that exists
 * in a store but hasn't reached Siren yet. The body carries `code`,
 * `propertyId`, `integration` and an optional `holderId`. The code is
 * recorded at that store with no store id, and Siren matches it when the
 * store sends it or a shopper uses it. The integration must be one the store
 * runs that provides coupons.
 */
class AddCoupon implements Controller, HasMiddleware, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCouponErrors;

    public function __construct(
        protected Response $response,
        protected CouponLinkService $links,
        protected CouponListService $list,
        protected CouponStores $stores,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected ?CouponPresenter $presenter = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $code = $request->getParam('code');
        $integration = $request->getParam('integration');
        $propertyId = $request->getParam('propertyId');
        $holder = $request->getParam('holderId');

        if (!is_string($code) || trim($code) === '' || mb_strlen(trim($code)) > Coupon::CODE_LENGTH) {
            return $this->response->setError('Send the code, up to ' . Coupon::CODE_LENGTH . ' characters.', 400);
        }

        if (!is_string($integration) || preg_match('/^[a-z0-9_-]{1,50}\z/', strtolower(trim($integration))) !== 1) {
            return $this->response->setError('Send the integration the code belongs to.', 400);
        }

        $holderId = $holder === null || $holder === '' ? null : self::idOrNull($holder);

        if ($holder !== null && $holder !== '' && $holderId === null) {
            return $this->response->setError('holderId must be a collaborator id.', 400);
        }

        $propertyId = is_numeric($propertyId) ? (int) $propertyId : 0;
        $integration = strtolower(trim($integration));

        try {
            if (!$this->stores->offers($propertyId, $integration)) {
                return $this->response->setError('That store runs no integration by that name that provides coupons.', 400);
            }

            $coupon = $this->links->linkAtStore($propertyId, $integration, trim($code), null, $holderId);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $this->response->setJson(['coupon' => $this->list->row($coupon, $this->presenter?->reachablePropertyIds())])->setStatus(201);
    }

    public function getEndpoint(): string
    {
        return '/coupons';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Alias::class)];
    }
}
