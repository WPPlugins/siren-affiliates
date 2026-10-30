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
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Kinds\CouponRecordKind;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Coupons\Service\Services\CouponPresenter;
use Siren\StoreRecords\Service\Services\StoreRecordMergeService;
use Throwable;

/**
 * POST /coupons/{id}/identities/{identityId}/split: "Split off" one store's
 * copy of a coupon into a coupon of its own, with the uses that came through
 * it and no collaborator linked. It's how a merge is undone, one store at a
 * time.
 */
class SplitCouponIdentity implements Controller, HasMiddleware, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCouponErrors;

    public function __construct(
        protected Response $response,
        protected StoreRecordMergeService $merges,
        protected CouponRecordKind $kind,
        protected CouponIdentityDatastore $identities,
        protected CouponPresenter $presenter,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $couponId = self::idOrNull($request->getParam('id'));
        $identityId = self::idOrNull($request->getParam('identityId'));

        try {
            if ($couponId === null || $identityId === null) {
                return $this->response->setError('That coupon doesn\'t exist.', 404);
            }

            $identity = $this->identities->find($identityId);

            if (!$identity instanceof CouponIdentity || $identity->getCouponId() !== $couponId) {
                return $this->response->setError('That store copy isn\'t part of this coupon.', 404);
            }

            $result = $this->merges->split($this->kind, $identityId);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        /** @var Coupon $from */
        $from = $this->kind->getRecords()->find($result->from->getId());
        /** @var Coupon $into */
        $into = $result->into;

        return $this->response->setJson(['coupon' => $this->presenter->presentReachable($from), 'split' => $this->presenter->presentReachable($into)])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/coupons/{id}/identities/{identityId}/split';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Alias::class)];
    }
}
