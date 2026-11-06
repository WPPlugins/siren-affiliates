<?php

namespace Siren\Transactions\Rest\Service;

use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsText;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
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
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Middlewares\CollaboratorAliasResolverMiddleware;
use Siren\Engagements\Core\Interfaces\CouponCodeHolder;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Core\Service\Services\ManualAttributionBatchService;
use Siren\Transactions\Rest\Service\Providers\TransactionsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for crediting a collaborator for transactions.
 *
 * Creates engagements, conversions, and obligations by attributing transactions
 * to a specified collaborator.
 *
 * Endpoint: POST /transactions/credit-collaborator
 *
 * Request body:
 * - transactionIds: array<int> - Array of transaction IDs to credit
 * - collaboratorId: int - The collaborator to credit
 * - type: string (optional) - The conversion type, defaults to 'sale'
 *
 * Example:
 * POST /transactions/credit-collaborator
 * {
 *   "transactionIds": [1, 2, 3],
 *   "collaboratorId": 42,
 *   "type": "sale"
 * }
 *
 * Response:
 * {
 *   "success": true,
 *   "affected": 3
 * }
 *
 * @see \Siren\Conversions\Core\Interfaces\ManualAttribution::attributeTransaction
 */
class CreditCollaborator implements Controller, HasMiddleware, HasValidations, HasInterceptors, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected TransactionsServiceConfigurationProvider $config;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected CollaboratorAliasesDatastore $aliasDatastore;
    protected ?CouponCodeHolder $couponHolders;
    protected ManualAttributionBatchService $attributionBatchService;
    protected LoggerStrategy $logger;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected TransactionDatastore $transactions;

    public function __construct(
        Response                                 $response,
        TransactionsServiceConfigurationProvider $config,
        CollaboratorDatastore                    $collaboratorDatastore,
        ManualAttributionBatchService            $attributionBatchService,
        LoggerStrategy                           $logger,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolver,
        CollaboratorAliasesDatastore             $aliasDatastore,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        TransactionDatastore $transactions,
        ?CouponCodeHolder $couponHolders = null
    ) {
        $this->references = $references;
        $this->transactions = $transactions;
        $this->response = $response;
        $this->config = $config;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->attributionBatchService = $attributionBatchService;
        $this->logger = $logger;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
        $this->aliasDatastore = $aliasDatastore;
        $this->couponHolders = $couponHolders;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Credits a collaborator for the specified transactions.
     *
     * @param Request $request The HTTP request containing transactionIds, collaboratorId, and optional type
     * @return Response Response with affected count or error
     */
    public function getResponse(Request $request): Response
    {
        $transactionIds = $request->getParam('transactionIds') ?? [];
        $collaboratorId = (int) $request->getParam('collaboratorId');
        $type = $request->getParam('type') ?? 'sale';

        try {
            $collaborator = $this->collaboratorDatastore->find($collaboratorId);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('Collaborator not found.', 404);
            return $this->response;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Error fetching collaborator.', 500);
            return $this->response;
        }

        // Narrows DataModel to Collaborator for the batch service (the datastore's
        // find() is typed to the base DataModel). An unexpected row shape is treated
        // as a missing collaborator rather than passed downstream.
        if (!$collaborator instanceof Collaborator) {
            $this->response->setError('Collaborator not found.', 404);
            return $this->response;
        }

        $affected = $this->attributionBatchService->attributeAll($transactionIds, $collaborator, $type);

        $this->response->setJson(['success' => true, 'affected' => $affected])->setStatus(200);

        return $this->response;
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Post;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/credit-collaborator';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Conversion::class),
            new CollaboratorAliasResolverMiddleware($this->aliasDatastore, couponHolders: $this->couponHolders),
            new ValidationMiddleware($this),
            // Caps the transaction list and drops ids that are not transactions
            // in the caller's scope. The collaborator is looked up in
            // getResponse(), which answers 404 for one that does not exist.
            $this->references->forBulkIds($this->transactions, 'transactionIds'),
            // Someone only invited is not credited until they accept.
            new \Siren\Collaborators\Service\Middlewares\RefuseInvitedCollaborator($this->collaboratorDatastore),
        ];
    }

    /**
     * Returns validation rules for the CreditCollaborator endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'transactionIds' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => IsListOf::ofIds()),
            'collaboratorId' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER)),
            // The conversion type to record. Defaults to "sale".
            'type' => (new ValidationSet())
                ->addValidation(fn() => (new IsText(Conversion::TYPE_LENGTH, 1))->nullable()),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
