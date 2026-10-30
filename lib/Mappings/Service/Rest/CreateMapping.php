<?php

namespace Siren\Mappings\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Core\Service\Rest\ApiErrorCode;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Events\CollaboratorLinkCreated;
use Siren\Mappings\Core\Interfaces\ReservedMappingTypes;
use Siren\Mappings\Core\Models\Adapters\MappingAdapter;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Mappings\Core\Services\ReservedTypeMatch;
use Siren\Products\Service\Services\ProductMappingUse;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsText;

/**
 * POST /mappings: links a collaborator to a record outside Siren.
 *
 * Body: `localId` (a collaborator id), `localType` (always `collaborator`),
 * `externalId` and `externalType`, such as a WordPress user (`user`), a
 * product (`wc_product`) or a form (`gf_form`). These are the links a person
 * makes on a site: who an account belongs to, and which collaborator a
 * product, course or form credits.
 *
 * Only collaborator links are written here. The links between orders,
 * transactions, leads and opportunities are made by the engine as events are
 * processed, and no route writes them.
 *
 * Answers 201 with the mapping. A link that already exists answers 409 with the code `mapping_exists`.
 * A type another flow owns ({@see ReservedMappingTypes}), such as the account
 * link on Siren Cloud, answers 403.
 */
class CreateMapping implements Controller, HasMiddleware, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    /** The only kind of Siren record a mapping may be written for here. */
    public const WRITABLE_LOCAL_TYPES = ['collaborator'];

    public function __construct(
        protected Response $response,
        protected MappingDatastore $mappings,
        protected CollaboratorDatastore $collaborators,
        protected MappingAdapter $adapter,
        protected ReferencedRecordsMiddlewareFactory $references,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected ?ReservedMappingTypes $reserved = null,
        protected ?EventStrategy $events = null,
        protected ?ProductMappingUse $productUse = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $this->productUse?->note($request, $this->response, 'POST /mappings');

        if ($this->isReserved(trim((string) $request->getParam('externalType')))) {
            return $this->response->setError('That kind of link is made only by the person it belongs to, from their own account.', 403);
        }

        try {
            $mapping = $this->mappings->create([
                'localId' => (int) $request->getParam('localId'),
                'localType' => (string) $request->getParam('localType'),
                'externalId' => trim((string) $request->getParam('externalId')),
                'externalType' => trim((string) $request->getParam('externalType')),
            ]);
        } catch (DuplicateEntryException $e) {
            return ApiErrorCode::respond($this->response, 'That link already exists.', 409, ApiErrorCode::MAPPING_EXISTS);
        } catch (DatastoreErrorException $e) {
            return $this->response->setError('Something went wrong while saving the link.', 500);
        }

        if (!$mapping instanceof Mapping) {
            return $this->response->setError('Something went wrong while saving the link.', 500);
        }

        // The link is saved. Siren Cloud writes a new product owner to the
        // activity of the collaborator and the Property the product is sold on.
        if ($mapping->getLocalType() === 'collaborator') {
            $this->events?->broadcast(new CollaboratorLinkCreated($mapping->getLocalId(), (string) $mapping->getExternalId(), $mapping->getExternalType()));
        }

        return $this->response->setJson($this->adapter->toArray($mapping))->setStatus(201);
    }

    /**
     * Whether another flow owns this external type, in any spelling the
     * table's collation matches. On Siren Cloud a `user` mapping links a
     * collaborator to a Siren account, and only the person makes that link,
     * by proving it is theirs.
     */
    protected function isReserved(string $externalType): bool
    {
        return $this->reserved !== null && ReservedTypeMatch::isReserved($externalType, $this->reserved->reservedExternalTypes());
    }

    public function getEndpoint(): string
    {
        return '/mappings';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Mapping::class),
            new ValidationMiddleware($this),
            // The collaborator must exist in the caller's organization.
            $this->references->forSubject(Mapping::class, ['localId' => $this->collaborators], ['localId']),
        ];
    }

    public function getValidations(): array
    {
        return [
            'localType' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsOneOf(self::WRITABLE_LOCAL_TYPES)),
            'externalId' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(Mapping::EXTERNAL_ID_MAX_LENGTH, 1, true)),
            'externalType' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(Mapping::EXTERNAL_TYPE_MAX_LENGTH, 1)),
        ];
    }
}
