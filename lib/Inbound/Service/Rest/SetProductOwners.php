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
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Inbound\Core\Exceptions\PropertyRequiredException;
use Siren\Inbound\Service\Services\ProductOwnerCatalogService;
use Siren\Mappings\Core\Exceptions\TooManyProductOwnersException;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Mappings\Core\Services\ProductOwnerService;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsText;
use Siren\Validations\Core\IsWholeNumber;

/**
 * PUT /product-owners: replaces the collaborators who own one product, on any
 * platform.
 *
 * Body: `source` (a source slug, such as `shopify@property:3`, `stripe` or a
 * connected property's `edd@property:5`), `productId` (the platform's product
 * id, such as `prod_NWjs8kKbJWmuuc` or `632910392`), and `collaboratorIds`,
 * the owners, up to {@see ProductOwnerService::MAX_OWNERS}. An empty or absent
 * list removes every owner.
 *
 * The same rules hold on every platform:
 *
 * - The product id has the shape the platform's ids have
 *   ({@see ProductOwnerCatalogService::productIdFormat()}). Shopify and every
 *   connected WordPress platform number their products, so a product id there
 *   is a whole number. A Stripe product id is any text. Answers 400 otherwise,
 *   except when the request removes every owner.
 * - Every owner is a collaborator in the caller's organization, on any
 *   source and any Property. Who earns is up to the programs that run on the
 *   product's Property and the owner's enrollment in them.
 * - A product has up to ten owners. Answers 400 for more.
 *
 * Each owner is written as every product panel writes it, a mapping under
 * `{source}_product`, so the engine pays the owners of each product line of
 * that source's orders. A connected property's owners are written under
 * `edd_product@property:5`, which is where the property's own product panel
 * reads them, and the panel can show the previous owners for up to
 * {@see ProductOwnerCatalogService::PROPERTY_PANEL_DELAY_SECONDS} seconds. A
 * source that is not one of the organization's fails validation like any
 * unknown source, so another organization's Property cannot be named.
 *
 * Answers 200 with the product, as {@see ListProductOwners} lists it.
 */
class SetProductOwners implements Controller, HasMiddleware, HasValidations, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected ProductOwnerCatalogService $catalog,
        protected CollaboratorDatastore $collaborators,
        protected ReferencedRecordsMiddlewareFactory $references,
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
        $source = (string) $request->getParam('source');
        $productId = trim((string) $request->getParam('productId'));
        $owners = self::ownerIds($request->getParam('collaboratorIds'));

        try {
            $source = $this->catalog->resolveSource($source);

            // A member limited to some Properties changes only their sources.
            if (!$this->catalog->reaches($source)) {
                return $this->response->setError('Not found.', 404);
            }

            // An id of another shape could never match a sale, so owners are
            // refused for it. Removing every owner is always allowed, so a row
            // saved before ids were checked can still be cleared.
            if ($owners !== [] && !$this->catalog->productIdFormat($source)->accepts($productId)) {
                return $this->response->setError(
                    ProductOwnerCatalogService::labelFor(ProductOwnerCatalogService::platformOf($source)) . ' product IDs are whole numbers, such as 77.',
                    400
                );
            }

            $this->catalog->assign($source, $productId, $owners);

            // The owners changed. assign() announced who was added and taken
            // off, so it shows in their activity and the Property's.
            $product = $this->catalog->product($source, $productId);
        } catch (PropertyRequiredException $e) {
            return $this->response->setError($e->getMessage(), 409);
        } catch (TooManyProductOwnersException $e) {
            return $this->response->setError($e->getMessage(), 400);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong while saving the owners.', 500);
        }

        return $this->response->setJson($product)->setStatus(200);
    }

    /**
     * The owner ids a request names, each once.
     *
     * @param mixed $ids
     * @return list<int>
     */
    public static function ownerIds($ids): array
    {
        if (!is_array($ids)) {
            return [];
        }

        $owners = [];

        foreach ($ids as $id) {
            $parsed = IsWholeNumber::parse($id);

            if ($parsed !== null && $parsed > 0) {
                $owners[] = $parsed;
            }
        }

        return array_values(array_unique($owners));
    }

    public function getEndpoint(): string
    {
        return '/product-owners';
    }

    public function getMethod(): string
    {
        return Method::Put;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->capabilityMiddleware->forCapability(Capabilities::ProductOwnership),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Mapping::class),
            new ValidationMiddleware($this),
            // Every owner must be a collaborator in the caller's organization.
            $this->references->forSubject(Mapping::class, [
                'collaboratorIds' => [$this->collaborators, static fn(mixed $ids): array => self::ownerIds($ids)],
            ]),
        ];
    }

    /**
     * The sources the organization can own products under. When they cannot
     * be read, none is valid, so nothing is written.
     *
     * @return string[]
     */
    protected function sourceSlugs(): array
    {
        try {
            return $this->catalog->sourceSlugs();
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }
    }

    public function getValidations(): array
    {
        return [
            'source' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsOneOf($this->sourceSlugs())),
            'productId' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(Mapping::EXTERNAL_ID_MAX_LENGTH, 1, true)),
            // Not required: a JSON body's empty list can read as absent, and
            // both mean the product has no owners.
            'collaboratorIds' => (new ValidationSet())
                ->addValidation(fn() => IsListOf::ofIds(ProductOwnerService::MAX_OWNERS)),
        ];
    }
}
