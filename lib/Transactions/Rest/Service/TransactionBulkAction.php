<?php

namespace Siren\Transactions\Rest\Service;

use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Service\Services\StatusBulkActionService;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Rest\Service\Providers\TransactionsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for performing bulk actions on transactions.
 *
 * Endpoint: POST /transactions/bulk
 *
 * Request body:
 * - action: string - The action to perform ('cancel', 'refund', 'delete')
 * - ids: array<int> - Array of transaction IDs to act on
 *
 * Actions:
 * - cancel: Sets transaction status to 'cancelled'
 * - refund: Sets transaction status to 'refunded'
 * - delete: Permanently removes transactions from database
 *
 * Example:
 * POST /transactions/bulk
 * {
 *   "action": "cancel",
 *   "ids": [1, 2, 3]
 * }
 *
 * Response:
 * {
 *   "success": true,
 *   "affected": 3
 * }
 */
class TransactionBulkAction implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    private const ACTION_AUTH_MAP = [
        'cancel' => ActionTypes::Update,
        'refund' => ActionTypes::Update,
        'delete' => ActionTypes::Delete,
    ];

    // 'delete' is a hard delete (see $deleteActions in getResponse); the rest map
    // an action to the status it writes.
    private const ACTION_STATUS_MAP = [
        'cancel' => 'cancelled',
        'refund' => 'refunded',
    ];

    protected TransactionsServiceConfigurationProvider $config;
    protected TransactionDatastore $datastore;
    protected StatusBulkActionService $statusBulkActions;
    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;

    public function __construct(
        Response                                 $response,
        TransactionsServiceConfigurationProvider $config,
        TransactionDatastore                     $datastore,
        StatusBulkActionService                  $statusBulkActions,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolver,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references
    ) {
        $this->references = $references;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->statusBulkActions = $statusBulkActions;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Performs bulk action on transactions.
     *
     * @param Request $request The HTTP request containing action and IDs
     * @return Response Response with affected count
     */
    public function getResponse(Request $request): Response
    {
        // 'delete' permanently removes the transaction; 'cancel'/'refund' write a
        // status. The shared service owns the iterate/try-catch/count loop; the
        // action set is already constrained by getValidations().
        $affected = $this->statusBulkActions->apply(
            $this->datastore,
            (string) $request->getParam('action'),
            $request->getParam('ids') ?? [],
            self::ACTION_STATUS_MAP,
            ['delete']
        );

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
        return $this->config->getEndpointBase() . '/bulk';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        $action = $request->getParam('action') ?? 'cancel';
        $authType = self::ACTION_AUTH_MAP[$action] ?? ActionTypes::Update;

        return [
            $this->createAuthMiddlewareFromCurrentContext($authType, Transaction::class),
            new ValidationMiddleware($this),
            // Caps the list, and keeps only ids that exist in the caller's scope.
            $this->references->forBulkIds($this->datastore),
        ];
    }

    /**
     * Returns validation rules for the TransactionBulkAction endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'action' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsAny(['cancel', 'refund', 'delete'])),
            'ids' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
