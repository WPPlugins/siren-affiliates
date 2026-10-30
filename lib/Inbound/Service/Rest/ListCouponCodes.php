<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Inbound\Service\Services\CouponCodeCatalogService;

/**
 * GET /coupon-codes: the coupon codes bound to collaborators in this
 * organization, newest first, each with the integration and Property it
 * belongs to.
 *
 * Query parameters, each optional:
 * - property: a Property's id, or `none` for codes that name no Property.
 *   `propertyId` works too, but on the dashboard it also narrows the whole
 *   request, including the Properties the dialog offers, to that Property.
 * - integration: an integration key such as `wc` or `shopify`, or `none` for
 *   older codes that name none.
 * - search: matches the code, or its collaborator's name or email.
 * - page and perPage: one page of the list. Without page, the first
 *   {@see CouponCodeCatalogService::MAX_LISTED} codes.
 *
 * Response:
 * ```
 * {
 *   "maxCodes": 1000, "total": 42, "page": 1, "perPage": 25,
 *   "stores": [{"slug": "shopify", "label": "Shopify"}, {"slug": "wc", "label": "WooCommerce"}, ...],
 *   "properties": [{"id": 5, "name": "Acme", "integrations": [{"slug": "wc", "label": "WooCommerce", "kind": "wordpress"}]}],
 *   "codes": [{
 *     "key": "coupon@source:wc@property:5|SAVE10", "code": "SAVE10", "type": "coupon@source:wc@property:5",
 *     "store": "wc", "source": "WooCommerce", "propertyId": 5, "property": {"id": 5, "name": "Acme"},
 *     "scope": "integration", "editable": true,
 *     "collaborator": {"id": 4, "name": "Jane Doe", "email": "...", "status": "active"},
 *     "dateIssued": "2026-10-17T09:00:00+00:00"
 *   }, ...]
 * }
 * ```
 *
 * `properties` lists the Properties a code can be bound on and the
 * integrations each runs, for the add and edit dialog. The same code can be
 * listed once per integration and Property.
 *
 * @see SetCouponCode
 * @see RemoveCouponCode
 */
class ListCouponCodes implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    /** The page size when a request asks for a page and names none. */
    public const PER_PAGE = 25;

    /** The largest page a request may ask for. */
    public const MAX_PER_PAGE = 100;

    public function __construct(
        protected Response $response,
        protected CouponCodeCatalogService $catalog,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $page = self::wholeNumber($request->getParam('page'));
        $perPage = min(self::MAX_PER_PAGE, self::wholeNumber($request->getParam('perPage')) ?? self::PER_PAGE);

        try {
            $listed = $this->catalog->list(
                self::propertyFilter($request->getParam('property') ?? $request->getParam('propertyId')),
                self::textFilter($request->getParam('integration')),
                (string) (self::textFilter($request->getParam('search')) ?? ''),
                $page,
                $perPage
            );
            $properties = $this->catalog->properties();
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong while loading coupon codes.', 500);
        }

        return $this->response->setJson([
            'maxCodes' => CouponCodeCatalogService::MAX_LISTED,
            'total' => $listed['total'],
            'page' => $page ?? 1,
            'perPage' => $page === null ? CouponCodeCatalogService::MAX_LISTED : $perPage,
            'stores' => $this->catalog->stores(),
            'properties' => $properties,
            'codes' => $listed['codes'],
        ])->setStatus(200);
    }

    /**
     * A Property filter: an id, `none`, or null for none given. Anything else
     * matches no Property, so it lists nothing.
     */
    protected static function propertyFilter(mixed $value): int|string|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value === CouponCodeCatalogService::NONE) {
            return CouponCodeCatalogService::NONE;
        }

        return self::wholeNumber($value) ?? 0;
    }

    protected static function textFilter(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    protected static function wholeNumber(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    public function getEndpoint(): string
    {
        return '/coupon-codes';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Alias::class),
        ];
    }
}
