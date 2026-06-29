<?php

namespace Siren\Distributions\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\FieldResolverMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\CanGetResolvedFields;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Distributions\Core\Services\DistributorPoolPercentageResolver;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Datastores\DistributionTransactionCompilers\Interfaces\DistributionTransactionCompilerDatastore;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces\DistributorMetricTypeDatastore;
use Siren\Distributions\Core\Events\DistributorResolverRegistryInitiated;
use Siren\Distributions\Core\Interfaces\DistributorScheduleStorageService;
use Siren\Incentives\Core\Interfaces\ProgramTransactionDetailProductSkuDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailLineItemTypesDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailMustBeOwnerSettingDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailProductCategoryDatastore;
use Siren\Distributions\Core\Models\Adapters\DistributionAdapter;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Models\Config;
use Siren\Distributions\Service\Providers\DistributorsServiceConfigurationProvider;
use Siren\Distributions\Service\Registries\DistributorFieldResolverRegistry;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving a single distributor by ID with field selection.
 *
 * Endpoint: GET /distributors/{id}
 *
 * Query parameters:
 * - fields: Comma-separated list of fields to include in response.
 *   If omitted, returns default core fields plus specialized fields.
 *
 * Available fields (registered via field resolvers):
 * - Core: id, name, description, distributionResolver, distributionPoolResolver, status, units, dateCreated, dateModified
 * - Extended: collaboratorCount
 *
 * Note: schedule, engagementTypes, transactionCompilers, revenuePercentage, and lineItemFilters
 * are always included as they are specialized domain fields.
 *
 * Examples:
 * - GET /distributors/123 (returns default fields + specialized fields)
 * - GET /distributors/123?fields=id,name,status,collaboratorCount
 *
 * @see \Siren\Distributions\Core\Models\Distributor
 */
class GetDistributorById implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    /**
     * Default fields returned when no ?fields= parameter is provided.
     */
    protected const DEFAULT_FIELDS = [
        'id',
        'name',
        'description',
        'distributionResolver',
        'distributionPoolResolver',
        'status',
        'units',
        'dateCreated',
        'dateModified',
    ];

    protected DistributorsServiceConfigurationProvider $config;
    protected DistributorDatastore $datastore;
    protected DistributionDatastore $distributionDatastore;
    protected DistributionAdapter $distributionAdapter;
    protected DistributorScheduleStorageService $scheduleStorage;
    protected DistributorMetricTypeDatastore $metricTypeDatastore;
    protected ConfigDatastore $configs;
    protected DistributionTransactionCompilerDatastore $transactionCompilerDatastore;
    protected DistributorPoolPercentageResolver $poolPercentages;
    protected TransactionDetailLineItemTypesDatastore $lineItemTypesDatastore;
    protected TransactionDetailMustBeOwnerSettingDatastore $ownershipDatastore;
    protected ProgramTransactionDetailProductSkuDatastore $skuDatastore;
    protected TransactionDetailProductCategoryDatastore $categoryDatastore;
    protected EventStrategy $event;
    protected LoggerStrategy $logger;
    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                     $response,
        DistributorsServiceConfigurationProvider     $config,
        DistributorDatastore                         $datastore,
        DistributorFieldResolverRegistry             $fieldResolverRegistry,
        DistributionDatastore                        $distributionDatastore,
        DistributionAdapter                          $distributionAdapter,
        DistributorScheduleStorageService            $scheduleStorage,
        DistributorMetricTypeDatastore               $metricTypeDatastore,
        ConfigDatastore                              $configs,
        DistributionTransactionCompilerDatastore     $transactionCompilerDatastore,
        DistributorPoolPercentageResolver            $poolPercentages,
        TransactionDetailLineItemTypesDatastore      $lineItemTypesDatastore,
        TransactionDetailMustBeOwnerSettingDatastore $ownershipDatastore,
        ProgramTransactionDetailProductSkuDatastore  $skuDatastore,
        TransactionDetailProductCategoryDatastore    $categoryDatastore,
        EventStrategy                                $event,
        LoggerStrategy                               $logger,
        AuthPolicyEvaluatorService                   $authPolicyEvaluatorService,
        CurrentContextResolverStrategy               $currentContextResolver,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->distributionDatastore = $distributionDatastore;
        $this->distributionAdapter = $distributionAdapter;
        $this->scheduleStorage = $scheduleStorage;
        $this->metricTypeDatastore = $metricTypeDatastore;
        $this->configs = $configs;
        $this->transactionCompilerDatastore = $transactionCompilerDatastore;
        $this->poolPercentages = $poolPercentages;
        $this->lineItemTypesDatastore = $lineItemTypesDatastore;
        $this->ownershipDatastore = $ownershipDatastore;
        $this->skuDatastore = $skuDatastore;
        $this->categoryDatastore = $categoryDatastore;
        $this->event = $event;
        $this->logger = $logger;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves a single distributor by ID with selected fields and specialized data.
     *
     * @param Request $request The HTTP request containing the distributor ID
     * @return Response Response with distributor data or error
     */
    public function getResponse(Request $request): Response
    {
        $id = (int) $request->getParam('id');

        try {
            $distributor = $this->datastore->find($id);

            // Get requested fields or use defaults
            // Support both 'fields' parameter and legacy 'include=extended'
            $fieldsParam = $request->getParam('fields');
            $include = $request->getParam('include') ?? '';

            if ($fieldsParam) {
                $fields = is_array($fieldsParam) ? $fieldsParam : explode(',', $fieldsParam);
            } elseif (str_contains($include, 'extended')) {
                // Legacy support: include=extended returns all fields
                $fields = array_merge(self::DEFAULT_FIELDS, ['collaboratorCount']);
            } else {
                $fields = self::DEFAULT_FIELDS;
            }

            // Use field resolver pattern for basic and extended fields
            $result = $this->getResolvedFields($fields, [$distributor])[0];

            // Always include specialized domain fields (not part of field resolver pattern)
            $result['schedule'] = $this->scheduleStorage->getSchedule($id);
            $result['engagementTypes'] = $this->resolveEngagementTypes($id);
            $result['transactionCompilers'] = $this->resolveTransactionCompilers($id);
            $result['revenuePercentage'] = $this->resolveRevenuePercentage($id);
            $result['lineItemFilters'] = $this->resolveLineItemFilters($id);

            // Include currentDistribution for extended (part of legacy extended fields)
            if (str_contains($include, 'extended') || (isset($fieldsParam) && in_array('currentDistribution', $fields))) {
                try {
                    $currentDistribution = $this->distributionDatastore->getCurrentDistribution($id);
                    $result['currentDistribution'] = $this->distributionAdapter->toArray($currentDistribution);
                } catch (RecordNotFoundException|DatastoreErrorException $e) {
                    $result['currentDistribution'] = null;
                }
            }

            $this->response->setJson($result)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong fetching data from the database.', 500);
        }

        return $this->response;
    }

    /**
     * Resolves engagement types (metric types) for a distributor.
     *
     * @param int $distributorId The distributor ID
     * @return array The engagement types in frontend-expected format
     */
    protected function resolveEngagementTypes(int $distributorId): array
    {
        try {
            $metricTypes = $this->metricTypeDatastore->getDistributorMetricTypes($distributorId);

            return array_map(function ($mt) {
                $args = [];
                $argRows = $this->configs->andWhere([
                    ['column' => 'type', 'operator' => '=', 'value' => 'distributorMetricTypeArg'],
                    ['column' => 'subtype', 'operator' => '=', 'value' => (string) $mt->getId()],
                ]);
                foreach ($argRows as $row) {
                    /** @var Config $row */
                    $args[$row->getKey()] = $row->getValue();
                }

                return [
                    'id' => $mt->getId(),
                    'type' => $mt->getMetricType(),
                    'calculationType' => $mt->getCalculationType(),
                    'calculationArgs' => $args,
                ];
            }, $metricTypes);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }

    /**
     * Resolves transaction compilers for a distributor.
     *
     * @param int $distributorId The distributor ID
     * @return array The transaction compiler identifiers
     */
    protected function resolveTransactionCompilers(int $distributorId): array
    {
        try {
            $compilers = $this->transactionCompilerDatastore->getDistributionTransactionCompilers($distributorId);

            return array_map(fn($tc) => $tc->getTransactionCompiler(), $compilers);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }

    /**
     * Resolves revenue percentage for a distributor from config storage.
     *
     * @param int $distributorId The distributor ID
     * @return int|null The revenue percentage or null if not set
     */
    protected function resolveRevenuePercentage(int $distributorId): ?int
    {
        try {
            return $this->poolPercentages->resolve($distributorId);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }
    }

    /**
     * Resolves line item filters for a distributor.
     *
     * @param int $distributorId The distributor ID
     * @return array|null The line item filters or null if none set
     */
    protected function resolveLineItemFilters(int $distributorId): ?array
    {
        try {
            $type = 'distribution';

            $withTypes = $this->lineItemTypesDatastore->getLineItemTypes($distributorId, $type);
            $collaboratorOwned = $this->ownershipDatastore->getRequiresOwnership($distributorId, $type);
            $withSkus = $this->skuDatastore->getProductSkus($distributorId, $type);
            $inCategories = $this->categoryDatastore->getProductCategories($distributorId, $type);

            if (empty($withTypes) && !$collaboratorOwned && empty($withSkus) && empty($inCategories)) {
                return null;
            }

            // Map singular types (stored in DB) to plural (expected by frontend)
            $typeMapping = [
                'product' => 'products',
                'subscription' => 'subscriptions',
            ];
            $normalizedTypes = !empty($withTypes)
                ? array_map(fn($t) => $typeMapping[$t] ?? $t, $withTypes)
                : null;

            return [
                'withTypes' => $normalizedTypes,
                'collaboratorOwned' => $collaboratorOwned,
                'withSkus' => $withSkus,
                'inCategories' => $inCategories ?: null,
            ];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Get;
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
        // Broadcast event to register field resolvers
        $this->event->broadcast(new DistributorResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Distributor::class),
            new FieldResolverMiddleware($this->fieldResolverRegistry),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
