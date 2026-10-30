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
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Interfaces\StoreCreditCodeAccess;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Service\Services\CouponLinkService;
use Siren\Coupons\Service\Services\CouponListService;
use Siren\Coupons\Service\Services\CouponPresenter;
use Siren\StoreRecords\Core\Exceptions\MergeRefusedException;
use Throwable;

/**
 * PATCH /coupons/{id}: changes who a coupon credits (`holderId`, null to
 * unlink) or the name the merchant knows it by (`code`). Linking needs
 * access to every store the coupon works at.
 */
class UpdateCoupon implements Controller, HasMiddleware, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCouponErrors;

    public function __construct(
        protected Response $response,
        protected CouponDatastore $coupons,
        protected CouponLinkService $links,
        protected CouponListService $list,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected ?StoreCreditCodeAccess $creditCodes = null,
        protected ?CouponPresenter $presenter = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $id = self::idOrNull($request->getParam('id'));
        $params = $request->getParams();

        try {
            if ($id === null) {
                return $this->response->setError('That coupon doesn\'t exist.', 404);
            }

            /** @var Coupon $current */
            $current = $this->coupons->find($id);

            if ($current->isStoreCredit() && $this->creditCodes?->canRead() === false) {
                return $this->response->setError('That coupon doesn\'t exist.', 404);
            }

            if (array_key_exists('holderId', $params)) {
                $holderId = $params['holderId'] === null || $params['holderId'] === '' ? null : self::idOrNull($params['holderId']);

                if ($params['holderId'] !== null && $params['holderId'] !== '' && $holderId === null) {
                    return $this->response->setError('holderId must be a collaborator id, or null to unlink.', 400);
                }

                $this->links->link($id, $holderId);
            }

            if (array_key_exists('code', $params)) {
                $code = is_string($params['code']) ? trim($params['code']) : '';

                if ($code === '' || mb_strlen($code) > Coupon::CODE_LENGTH) {
                    throw new MergeRefusedException(\esc_html('A coupon needs a code of up to ' . Coupon::CODE_LENGTH . ' characters.'));
                }

                $this->links->rename($id, $code);
            }

            /** @var Coupon $coupon */
            $coupon = $this->coupons->find($id);

            // A member limited to some stores reads only the coupons that
            // work at one of them, as GET /coupons/{id} answers.
            if ($this->presenter !== null && $this->presenter->presentReachable($coupon) === null) {
                return $this->response->setError('That coupon doesn\'t exist.', 404);
            }

            $row = $this->list->row($coupon, $this->presenter?->reachablePropertyIds());
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $this->response->setJson(['coupon' => $row])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/coupons/{id}';
    }

    public function getMethod(): string
    {
        return Method::Patch;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Alias::class)];
    }
}
