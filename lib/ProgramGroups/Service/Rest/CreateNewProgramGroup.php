<?php

namespace Siren\ProgramGroups\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Traits\CreateController;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Service\Validations\IdsExist;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\ProgramGroups\Core\Datastores\ProgramGroup\Interfaces\ProgramGroupDatastore;
use Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\Interfaces\ProgramsProgramGroupsDatastore;
use Siren\ProgramGroups\Core\Models\Adapters\ProgramGroupAdapter;
use Siren\ProgramGroups\Core\Models\ProgramGroup;
use Siren\ProgramGroups\Service\Providers\ProgramGroupsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for creating a new program group.
 *
 * Endpoint: POST /program-groups
 *
 * Request body:
 * {
 *   "name": "string",
 *   "description": "string",
 *   "sorter": "oldestBindingWins|newestBindingWins"
 * }
 *
 * Response: Created program group with 201 status
 */
class CreateNewProgramGroup implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CreateController;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected ProgramGroupsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected EventStrategy $event;
    protected ProgramsProgramGroupsDatastore $programsProgramGroups;
    protected ProgramDatastore $programDatastore;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                  $response,
        ProgramGroupsServiceConfigurationProvider $config,
        ProgramGroupDatastore                     $datastore,
        ProgramGroupAdapter                       $adapter,
        LoggerStrategy                            $logger,
        EventStrategy                             $event,
        AuthPolicyEvaluatorService                $authPolicyEvaluatorService,
        CurrentContextResolverStrategy            $currentContextResolverStrategy,
        ProgramsProgramGroupsDatastore            $programsProgramGroups,
        ProgramDatastore                          $programDatastore,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->adapter = $adapter;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->programsProgramGroups = $programsProgramGroups;
        $this->programDatastore = $programDatastore;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Builds the attributes used to create the program group.
     *
     * @param Request $request The HTTP request containing program group data
     * @return array The attributes for creating the program group
     */
    protected function buildAttributes(Request $request): array
    {
        return [
            'name' => $request->getParam('name'),
            'description' => $request->getParam('description'),
            'sorter' => $request->getParam('sorter'),
        ];
    }

    /**
     * Creates a new program group and binds programs if provided.
     *
     * Overrides the CreateController trait to handle program associations after creation.
     *
     * @param Request $request The HTTP request
     * @return Response The response with created program group
     */
    public function getResponse(Request $request): Response
    {
        try {
            $attributes = $this->buildAttributes($request);
            /** @var ProgramGroup $record */
            $record = $this->datastore->create($attributes);

            // Bind programs to the newly created group if provided
            if ($request->hasParam('programs') && !empty($request->getParam('programs'))) {
                $this->syncProgramAssociations($record->getId(), $request->getParam('programs'));
            }

            $this->response->setJson($this->adapter->toArray($record))->setStatus(201);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when creating the program group.', 500);
        }

        return $this->response;
    }

    /**
     * Syncs program associations for a program group.
     *
     * @param int $groupId The program group ID
     * @param array $programIds Array of program IDs to associate
     * @return void
     * @throws DatastoreErrorException
     */
    protected function syncProgramAssociations(int $groupId, array $programIds): void
    {
        foreach ($programIds as $programId) {
            try {
                $this->programsProgramGroups->create([
                    'programId' => (int) $programId,
                    'groupId' => $groupId,
                ]);
            } catch (DuplicateEntryException $e) {
                // Program already in a group (programId is primary key), skip
                $this->logger->debug("Program {$programId} is already in a group, skipping");
            }
        }
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase();
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, ProgramGroup::class),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        $requiredString = (new ValidationSet())->setRequired()
            ->addValidation(fn() => new IsType(BasicTypes::String));

        return [
            'name' => $requiredString,
            'description' => $requiredString,
            'sorter' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsAny(['oldestBindingWins', 'newestBindingWins'])),
            'programs' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Array))
                ->addValidation(fn() => new IdsExist($this->programDatastore, $this->logger)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
