<?php

namespace Siren\Mappings\Service\Rest;

use Siren\Mappings\Core\Interfaces\ReservedMappingTypes;
use Siren\Mappings\Core\Services\ReservedTypeMatch;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsText;
use Siren\Validations\Core\IsWholeNumber;

/**
 * DELETE /mappings: removes links between a collaborator and records outside
 * Siren.
 *
 * Query parameters:
 * - localType: always `collaborator`, see {@see CreateMapping}
 * - localId: removes every link of that collaborator, or with externalType
 *   only that collaborator's links of that type
 * - externalId and externalType: removes every collaborator link of that
 *   outside record, such as a deleted WordPress user or a product whose
 *   credited collaborators are being replaced
 *
 * Answers 200 with `{"deleted": true}`, also when nothing matched. A type
 * another flow owns ({@see ReservedMappingTypes}), such as the account link on
 * Siren Cloud, answers 403, and removing every link of a collaborator leaves
 * it in place.
 */
class DeleteMappings implements Controller, HasMiddleware, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected MappingDatastore $mappings,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected ?ReservedMappingTypes $reserved = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $clauses = [
            ['column' => 'localType', 'operator' => '=', 'value' => (string) $request->getParam('localType')],
        ];

        $localId = IsWholeNumber::parse($request->getParam('localId'));
        $externalId = trim((string) ($request->getParam('externalId') ?? ''));
        $externalType = trim((string) ($request->getParam('externalType') ?? ''));

        if ($externalId !== '' && $externalType === '') {
            return $this->response->setError('Send externalId with its externalType.', 400);
        }

        // A type alone would remove every link of that type.
        if ($localId === null && $externalId === '') {
            return $this->response->setError('Send a localId, or an externalId with its externalType.', 400);
        }

        if ($localId !== null) {
            $clauses[] = ['column' => 'localId', 'operator' => '=', 'value' => $localId];
        }

        $reserved = $this->reserved === null ? [] : $this->reserved->reservedExternalTypes();

        if ($externalType !== '' && ReservedTypeMatch::isReserved($externalType, $reserved)) {
            return $this->response->setError('That kind of link is removed only by the person it belongs to, from their own account.', 403);
        }

        if ($externalType !== '') {
            $clauses[] = ['column' => 'externalType', 'operator' => '=', 'value' => $externalType];
        } elseif ($reserved !== []) {
            // Removing every link of a collaborator leaves the reserved ones.
            // The collation makes NOT IN skip every spelling of them.
            $clauses[] = ['column' => 'externalType', 'operator' => 'NOT IN', 'value' => array_values($reserved)];
        }

        if ($externalId !== '') {
            $clauses[] = ['column' => 'externalId', 'operator' => '=', 'value' => $externalId];
        }

        try {
            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
            $this->mappings->deleteWhere($clauses);
        } catch (DatastoreErrorException $e) {
            return $this->response->setError('Something went wrong while removing the links.', 500);
        }

        return $this->response->setJson(['deleted' => true])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/mappings';
    }

    public function getMethod(): string
    {
        return Method::Delete;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, Mapping::class),
            new ValidationMiddleware($this),
        ];
    }

    public function getValidations(): array
    {
        return [
            'localType' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsOneOf(CreateMapping::WRITABLE_LOCAL_TYPES)),
            'localId' => (new ValidationSet())->addValidation(fn() => (new IsWholeNumber(1))->nullable()),
            'externalId' => (new ValidationSet())
                ->addValidation(fn() => (new IsText(Mapping::EXTERNAL_ID_MAX_LENGTH, 0, true))->nullable()),
            'externalType' => (new ValidationSet())
                ->addValidation(fn() => (new IsText(Mapping::EXTERNAL_TYPE_MAX_LENGTH))->nullable()),
        ];
    }
}
