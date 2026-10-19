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
use Siren\Inbound\Service\Services\ProductOwnerCatalogService;
use Siren\Inbound\Service\Services\ProductOwnershipService;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsText;
use Siren\Validations\Core\IsWholeNumber;

/**
 * PUT /product-owners: replaces the collaborators who own one product sold
 * through an inbound source.
 *
 * Body: `source` (an inbound source slug, such as `stripe`), `productId` (the
 * platform's product id, such as `prod_NWjs8kKbJWmuuc` or `632910392`), and
 * `collaboratorIds`, the owners. An empty or absent list removes every owner.
 *
 * Each owner is written as WordPress writes product ownership, a mapping
 * under `{source}_product`, so the engine pays the owners of each product
 * line of that source's orders. Every owner must be a collaborator in the
 * caller's organization.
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
            $this->catalog->assign($source, $productId, $owners);
            $product = $this->catalog->product($source, $productId);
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

    public function getValidations(): array
    {
        return [
            'source' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsOneOf($this->catalog->sourceSlugs())),
            'productId' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(Mapping::EXTERNAL_ID_MAX_LENGTH, 1, true)),
            // Not required: a JSON body's empty list can read as absent, and
            // both mean the product has no owners.
            'collaboratorIds' => (new ValidationSet())
                ->addValidation(fn() => IsListOf::ofIds(ProductOwnershipService::MAX_OWNERS)),
        ];
    }
}
