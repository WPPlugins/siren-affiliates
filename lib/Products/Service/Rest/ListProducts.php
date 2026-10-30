<?php

namespace Siren\Products\Service\Rest;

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
use Siren\Products\Core\Kinds\ProductRecordKind;
use Siren\Products\Core\Models\Product;
use Siren\Products\Core\Models\ProductOwner;
use Siren\Products\Service\Services\ProductCatalog;
use Siren\StoreRecords\Service\Services\RecordCapabilityService;
use Throwable;

/**
 * GET /products: a page of Siren's products, each with the stores that sell
 * it, its owners and how many possible matches it has.
 *
 * Filters, all optional: `propertyId` and `integration` (any listing
 * matches), `sold` (has a live listing), `ownerId`, `hasMatches` (has an open
 * suggestion), `search` (the product's name, and each store's name, SKU or id
 * for it), `page` and `perPage` (up to 100). Merged products are left out.
 *
 * `capability` says whether an active integration provides products, from
 * the shared record capability service, so the screen can explain products
 * kept from before.
 */
class ListProducts implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersProductErrors;

    public function __construct(
        protected Response $response,
        protected ProductCatalog $catalog,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected ?RecordCapabilityService $capabilities = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $page = self::idOrNull($request->getParam('page')) ?? 1;
        $perPage = min(ProductCatalog::MAX_PER_PAGE, self::idOrNull($request->getParam('perPage')) ?? 25);
        $propertyId = $request->getParam('propertyId');
        $integration = $request->getParam('integration');

        if ($propertyId !== null && $propertyId !== '' && (!is_numeric($propertyId) || (int) $propertyId < 0)) {
            return $this->response->setError('propertyId must be a Property id, or 0 for every Property.', 400);
        }

        if ($integration !== null && (!is_string($integration) || preg_match('/^[a-z0-9_-]{0,50}\z/', $integration) !== 1)) {
            return $this->response->setError('integration must name an integration, such as wc or shopify.', 400);
        }

        try {
            $listed = $this->catalog->page([
                'propertyId' => $propertyId === null || $propertyId === '' ? null : (int) $propertyId,
                'integration' => is_string($integration) && $integration !== '' ? $integration : null,
                'ownerId' => self::idOrNull($request->getParam('ownerId')),
                'sold' => self::flag($request->getParam('sold')),
                'hasMatches' => self::flag($request->getParam('hasMatches')),
                'search' => is_string($request->getParam('search')) ? mb_substr((string) $request->getParam('search'), 0, 100) : '',
            ], $page, $perPage);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $this->response->setJson([
            'products' => $listed['items'],
            'total' => $listed['total'],
            'page' => $page,
            'perPage' => $perPage,
            'maxOwners' => ProductOwner::MAX_PER_PRODUCT,
            'capability' => $this->capability(),
        ])->setStatus(200);
    }

    /**
     * Whether an active integration provides products, for the screen's
     * banner, or null when Siren can't tell here.
     *
     * @return array<string, mixed>|null
     */
    protected function capability(): ?array
    {
        $capability = $this->capabilities?->forCurrentMember()[ProductRecordKind::KIND] ?? null;

        return $capability?->toArray();
    }

    /**
     * @param mixed $value
     */
    protected static function flag($value): bool
    {
        return in_array($value, [true, 1, '1', 'true'], true);
    }

    public function getEndpoint(): string
    {
        return '/products';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Product::class)];
    }
}
