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
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Coupons\Service\Services\CouponLinkService;
use Siren\Coupons\Service\Services\CouponPresenter;
use Siren\StoreRecords\Service\Services\StoreIntegrations;
use Throwable;

/**
 * PUT /coupons/link: links or unlinks the coupon one store names, by its code
 * or the store's own id for it. It's for a store's coupon panel and for
 * older callers that know only a store's code.
 *
 * Body: `{"propertyId": 5, "integration": "wc", "code": "SAVE20", "platformId": "881", "holderId": 12}`.
 * `holderId` null unlinks. It records the store's coupon when Siren doesn't
 * have it, and when the coupon also works at stores the member can't reach,
 * it splits this store off first, so a store-level request only ever changes
 * that store. An integration the store doesn't run answers 422.
 */
class LinkCoupon implements Controller, HasMiddleware, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCouponErrors;

    public function __construct(
        protected Response $response,
        protected CouponLinkService $links,
        protected CollaboratorDatastore $collaborators,
        protected CouponPresenter $presenter,
        protected StoreIntegrations $stores,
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
        $integration = $request->getParam('integration');
        $code = $request->getParam('code');
        $platformId = $request->getParam('platformId');
        $holder = $request->getParam('holderId');

        if (!is_numeric($propertyId ?? 0) || !is_string($integration) || preg_match('/^[a-z0-9_-]{1,50}\z/', strtolower(trim($integration))) !== 1) {
            return $this->response->setError('Send the store as propertyId and integration.', 400);
        }

        if ((!is_string($code) || trim($code) === '') && (!is_scalar($platformId) || trim((string) $platformId) === '')) {
            return $this->response->setError('Name the coupon by its code or by the store\'s id for it.', 400);
        }

        $holderId = $holder === null ? null : self::idOrNull($holder);

        if ($holder !== null && $holderId === null) {
            return $this->response->setError('holderId must be a collaborator id, or null to unlink.', 400);
        }

        $integration = strtolower(trim($integration));

        try {
            if (!$this->stores->runs((int) ($propertyId ?? 0), $integration)) {
                return $this->response->setError(sprintf('That store doesn\'t run the "%s" integration.', $integration), 422);
            }

            if ($holderId !== null) {
                $this->collaborators->find($holderId);
            }

            $coupon = $this->links->linkAtStore(
                (int) ($propertyId ?? 0),
                $integration,
                is_string($code) ? $code : null,
                is_scalar($platformId) ? (string) $platformId : null,
                $holderId
            );
        } catch (\Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException $e) {
            return $this->response->setError($holderId !== null ? 'That collaborator doesn\'t exist.' : 'That coupon doesn\'t exist.', 404);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $this->response->setJson(['coupon' => $this->presenter->presentReachable($coupon)])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/coupons/link';
    }

    public function getMethod(): string
    {
        return Method::Put;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Alias::class)];
    }
}
