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
use Siren\Coupons\Core\Interfaces\StoreCreditCodeAccess;
use Siren\Coupons\Service\Services\CouponListService;
use Throwable;

/**
 * GET /coupons: Siren's coupons, one row each, with the stores each works
 * at, its collaborator, its uses and its open merge suggestions.
 *
 * Filters: `propertyId` and `integration` (a coupon matches when one of its
 * store copies does), `search` (a code, a store id or a collaborator's
 * name), `linked` (`yes` or `no`), `holderId`, `kind` (`attribution`, the
 * default, or `credit`), `includeRemoved`, `suggested`, `transactionId` (the
 * coupons used on that sale), `page` and `perPage`.
 */
class ListCoupons implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCouponErrors;

    public function __construct(
        protected Response $response,
        protected CouponListService $list,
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
        $integer = fn (string $key): ?int => is_numeric($request->getParam($key)) ? (int) $request->getParam($key) : null;
        $flag = fn (string $key): bool => in_array($request->getParam($key), [true, 1, '1', 'true', 'yes'], true);
        $linked = $request->getParam('linked');

        $filters = [
            'propertyId' => $integer('propertyId'),
            'integration' => is_string($request->getParam('integration')) ? strtolower(trim($request->getParam('integration'))) : null,
            'search' => is_string($request->getParam('search')) ? $request->getParam('search') : null,
            'linked' => $linked === null || $linked === '' ? null : in_array($linked, [true, 1, '1', 'true', 'yes'], true),
            'holderId' => $integer('holderId'),
            'kind' => $request->getParam('kind') === 'credit' ? 'credit' : 'attribution',
            'includeRemoved' => $flag('includeRemoved'),
            'suggested' => $flag('suggested'),
            'transactionId' => $integer('transactionId'),
        ];

        if ($filters['kind'] === 'credit' && $this->creditCodes?->canRead() === false) {
            return $this->response->setError('Reading store credit codes needs access to store credit.', 403);
        }

        $page = max(1, $integer('page') ?? 1);
        $perPage = min(100, max(1, $integer('perPage') ?? 25));

        try {
            $result = $this->list->list($filters, $page, $perPage);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $this->response->setJson($result)->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/coupons';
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
