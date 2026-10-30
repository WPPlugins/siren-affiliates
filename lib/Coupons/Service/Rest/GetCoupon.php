<?php

namespace Siren\Coupons\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Interfaces\StoreCreditCodeAccess;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Service\Services\CouponListService;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;
use Throwable;

/**
 * GET /coupons/{id}: one coupon. A merged coupon answers with the coupon it
 * was merged into, and says so in `mergedFrom`, so old links still resolve.
 */
class GetCoupon implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCouponErrors;

    public function __construct(
        protected Response $response,
        protected CouponDatastore $coupons,
        protected CouponListService $list,
        protected ReachableProperties $reachable,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected ?StoreCreditCodeAccess $creditCodes = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $id = self::idOrNull($request->getParam('id'));

        try {
            if ($id === null) {
                throw new RecordNotFoundException('No coupon.');
            }

            $coupon = $this->coupons->find($id);
            $from = null;

            for ($hop = 0; $coupon instanceof Coupon && $coupon->isMerged() && $hop < 10; $hop++) {
                $from ??= $coupon->getId();
                $coupon = $this->coupons->find((int) $coupon->getMergedIntoId());
            }

            if (!$coupon instanceof Coupon || ($coupon->isStoreCredit() && $this->creditCodes?->canRead() === false)) {
                throw new RecordNotFoundException('No coupon.');
            }

            $reachable = $this->reachable->getReachablePropertyIds();
            $item = $this->list->row($coupon, $reachable);

            if ($reachable !== null && $item['identities'] === []) {
                throw new RecordNotFoundException('No coupon at a reachable store.');
            }
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $this->response->setJson(['coupon' => $item, 'mergedFrom' => $from])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/coupons/{id}';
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
