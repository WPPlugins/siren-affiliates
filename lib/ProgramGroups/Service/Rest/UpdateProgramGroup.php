<?php

namespace Siren\ProgramGroups\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\RecordExistsMiddleware;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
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
use Siren\ProgramGroups\Core\Models\Builder\ProgramGroupBuilder;
use Siren\ProgramGroups\Core\Models\ProgramGroup;
use Siren\ProgramGroups\Service\Providers\ProgramGroupsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * PUT endpoint for updating a program group.
 *
 * Endpoint: PUT /program-groups/{id}
 *
 * Request body (all fields optional):
 * {
 *   "name": "string",
 *   "description": "string",
 *   "sorter": "oldestBindingWins|newestBindingWins"
 * }
 *
 * Response: Updated program group with 200 status
 */
class UpdateProgramGroup implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected ProgramGroupsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ProgramGroupDatastore $datastore;
    protected ProgramGroupAdapter $adapter;
    protected EventStrategy $event;
    protected Response $response;
    protected LoggerStrategy $logger;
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
     * Updates a program group.
     *
     * @param Request $request The HTTP request containing program group data
     * @return Response Response with updated program group data and 200 status
     */
    public function getResponse(Request $request): Response
    {
        try {
            $id = (int) $request->getParam('id');

            $builder = new ProgramGroupBuilder();
            $builder
                ->setName($request->getParam('name'))
                ->setDescription($request->getParam('description'))
                ->setSorter($request->getParam('sorter'));

            $this->datastore->update($id, $builder->build());

            // Sync program associations if programs parameter is provided
            if ($request->hasParam('programs')) {
                $this->syncProgramAssociations($id, $request->getParam('programs') ?? []);
            }

            /** @var ProgramGroup $programGroup */
            $programGroup = $this->datastore->find($id);

            $this->response->setJson($this->adapter->toArray($programGroup))->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when updating the program group.', 500);
        }

        return $this->response;
    }

    /**
     * Syncs program associations for a program group.
     * Removes existing associations and creates new ones based on provided program IDs.
     *
     * @param int $groupId The program group ID
     * @param array $programIds Array of program IDs to associate
     * @return void
     * @throws DatastoreErrorException
     */
    protected function syncProgramAssociations(int $groupId, array $programIds): void
    {
        // Delete existing associations for this group
        $this->programsProgramGroups->deleteWhere([
            ['column' => 'groupId', 'operator' => '=', 'value' => $groupId]
        ]);

        // Create new associations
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
    public function getMethod(): string
    {
        return Method::Put;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/{id}';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, ProgramGroup::class),
            new ValidationMiddleware($this),
            new RecordExistsMiddleware($this->datastore, 'id'),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'name' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::String)),
            'description' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::String)),
            'sorter' => (new ValidationSet())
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
