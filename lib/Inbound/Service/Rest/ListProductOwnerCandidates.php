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
use Siren\Inbound\Core\Exceptions\PropertyRequiredException;
use Siren\Inbound\Service\Services\ProductOwnerCatalogService;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;
use Siren\Validations\Core\IsWholeNumber;

/**
 * GET /product-owners/collaborators: the collaborators who may own a source's
 * products, for the owner picker.
 *
 * Query: `source` (required, as {@see ListProductOwners} names it), `search`
 * (name, nickname or email), `page` and `perPage` (up to
 * {@see self::MAX_PER_PAGE}).
 *
 * The rule is the one {@see SetProductOwners} holds every platform to: any
 * collaborator in the organization may own a product, whatever its source or
 * Property. Deleted collaborators are left out. A source the caller cannot
 * reach answers 404.
 *
 * Answers `{items: [{id, name, email, status}], total, page, perPage}`.
 */
class ListProductOwnerCandidates implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    /** The most collaborators one page lists. */
    public const MAX_PER_PAGE = 100;

    /** The page size when the request names none. */
    public const DEFAULT_PER_PAGE = 10;

    public function __construct(
        protected Response $response,
        protected ProductOwnerCatalogService $catalog,
        protected RequiresCapabilityMiddlewareFactory $capabilityMiddleware,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $source = $request->getParam('source');
        $search = $request->getParam('search');
        $page = IsWholeNumber::parse($request->getParam('page'));
        $perPage = IsWholeNumber::parse($request->getParam('perPage'));
        $page = $page !== null && $page > 0 ? $page : 1;
        $perPage = $perPage !== null && $perPage > 0 ? min($perPage, self::MAX_PER_PAGE) : self::DEFAULT_PER_PAGE;

        if (!is_string($source) || trim($source) === '') {
            return $this->response->setError('Name the source whose owners are being chosen.', 400);
        }

        try {
            $source = $this->catalog->resolveSource(trim($source));

            if (!in_array($source, $this->catalog->sourceSlugs(), true) || !$this->catalog->reaches($source)) {
                return $this->response->setError('Not found.', 404);
            }

            $found = $this->catalog->candidates($source, is_string($search) ? $search : '', $page, $perPage);
        } catch (PropertyRequiredException $e) {
            return $this->response->setError($e->getMessage(), 409);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong while loading collaborators.', 500);
        }

        return $this->response->setJson([
            'items' => $found['items'],
            'total' => $found['total'],
            'page' => $page,
            'perPage' => $perPage,
        ])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/product-owners/collaborators';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->capabilityMiddleware->forCapability(Capabilities::ProductOwnership),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Mapping::class),
        ];
    }
}
