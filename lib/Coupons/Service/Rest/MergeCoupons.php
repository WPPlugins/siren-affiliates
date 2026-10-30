<?php

namespace Siren\Coupons\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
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
use Siren\Coupons\Core\Kinds\CouponRecordKind;
use Siren\Coupons\Service\Services\CouponPresenter;
use Siren\StoreRecords\Core\Models\MergeAnswers;
use Siren\StoreRecords\Service\Services\StoreRecordMergeService;
use Throwable;

/**
 * POST /coupons/merge: merges Siren coupons into the one the merchant keeps.
 * "Merge with…" on one row and the bulk "Merge" on selected rows both call
 * it.
 *
 * Body: `{"survivorId": 1, "couponIds": [2, 3], "holderId": 12}`. When the
 * coupons are linked to different collaborators, `holderId` says which one
 * the survivor keeps. Without it the route answers 409 with the question and
 * its choices, and nothing is merged. The member must reach every store the
 * coupons work at.
 */
class MergeCoupons implements Controller, HasMiddleware, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCouponErrors;

    public function __construct(
        protected Response $response,
        protected StoreRecordMergeService $merges,
        protected CouponRecordKind $kind,
        protected CouponPresenter $presenter,
        protected LoggerStrategy $logger,
        protected CurrentUserResolverStrategy $users,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $survivorId = self::idOrNull($request->getParam('survivorId'));
        $couponIds = $request->getParam('couponIds');

        if ($survivorId === null || !is_array($couponIds) || $couponIds === []) {
            return $this->response->setError('Send the coupon to keep as survivorId, and the coupons to merge into it as couponIds.', 400);
        }

        $ids = [];
        foreach ($couponIds as $id) {
            $id = self::idOrNull($id);

            if ($id === null) {
                return $this->response->setError('couponIds must list coupon ids.', 400);
            }

            $ids[] = $id;
        }

        $holderId = self::idOrNull($request->getParam('holderId'));
        $actor = $this->users->getCurrentUser()?->getId();

        try {
            $result = $this->merges->merge($this->kind, $survivorId, $ids, new MergeAnswers($holderId === null ? [] : [CouponRecordKind::CONFLICT_HOLDER => $holderId]), is_numeric($actor) ? (int) $actor : null);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        /** @var \Siren\Coupons\Core\Models\Coupon $survivor */
        $survivor = $result->survivor;

        return $this->response->setJson(['coupon' => $this->presenter->present($survivor), 'mergedIds' => $result->mergedIds()])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/coupons/merge';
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
