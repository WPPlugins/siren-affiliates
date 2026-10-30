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
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Kinds\CouponRecordKind;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Coupons\Service\Services\CouponPresenter;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;
use Siren\StoreRecords\Core\Models\MergeSuggestion;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Service\Services\MergeSuggestionService;
use Throwable;

/**
 * GET /coupons/suggestions: open suggestions that two coupons may be one,
 * strongest first, each with both coupons. `propertyId` keeps those where
 * either coupon works at that Property. A member limited to some Properties
 * sees a pair only when both coupons work at a store they can reach.
 */
class ListCouponSuggestions implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCouponErrors;

    /** The most suggestions one answer lists. */
    public const LIMIT = 100;

    public function __construct(
        protected Response $response,
        protected MergeSuggestionService $suggestions,
        protected CouponRecordKind $kind,
        protected CouponIdentityDatastore $identities,
        protected CouponPresenter $presenter,
        protected ReachableProperties $reachable,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $propertyId = $request->getParam('propertyId');
        $propertyId = is_numeric($propertyId) ? (int) $propertyId : null;
        $reachable = $this->reachable->getReachablePropertyIds();

        try {
            $rows = Rows::of($this->kind->getSuggestions()->andWhere(
                [['column' => 'state', 'operator' => '=', 'value' => MergeSuggestion::STATE_OPEN]],
                500,
                null,
                'strength',
                'DESC'
            ), MergeSuggestion::class);

            $items = [];
            foreach ($rows as $row) {
                $first = $this->kind->getRecords()->find($row->getRecordId());
                $second = $this->kind->getRecords()->find($row->getOtherRecordId());

                if (!$first instanceof Coupon || !$second instanceof Coupon) {
                    continue;
                }

                $firstStores = $this->storesOf($first->getId());
                $secondStores = $this->storesOf($second->getId());

                if ($propertyId !== null && !in_array($propertyId, [...$firstStores, ...$secondStores], true)) {
                    continue;
                }

                if ($reachable !== null && (array_intersect($firstStores, $reachable) === [] || array_intersect($secondStores, $reachable) === [])) {
                    continue;
                }

                $items[] = [
                    'id' => $row->getId(),
                    'signal' => $row->getSignal(),
                    'strength' => $row->getStrength(),
                    'coupons' => [$this->presenter->presentReachable($first), $this->presenter->presentReachable($second)],
                ];

                if (count($items) >= self::LIMIT) {
                    break;
                }
            }
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $this->response->setJson(['data' => $items])->setStatus(200);
    }

    /**
     * The Properties a coupon's live identities belong to.
     *
     * @return list<int>
     */
    protected function storesOf(int $couponId): array
    {
        $identities = Rows::of($this->identities->andWhere([
            ['column' => 'couponId', 'operator' => '=', 'value' => $couponId],
            ['column' => 'deleted', 'operator' => '=', 'value' => 0],
        ]), CouponIdentity::class);

        return array_values(array_unique(array_map(fn (CouponIdentity $identity) => $identity->getPropertyId(), $identities)));
    }

    public function getEndpoint(): string
    {
        return '/coupons/suggestions';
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
