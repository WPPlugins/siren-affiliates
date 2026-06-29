<?php

namespace Siren\Transactions\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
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
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Service\Providers\TransactionsServiceConfigurationProvider;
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

    protected TransactionsServiceConfigurationProvider $config;
    protected TransactionDatastore $datastore;
    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                 $response,
        TransactionsServiceConfigurationProvider $config,
        TransactionDatastore                     $datastore,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolver,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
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
        $action = $request->getParam('action');
        $ids = $request->getParam('ids') ?? [];
        $affected = 0;

        foreach ($ids as $id) {
            try {
                if ($action === 'delete') {
                    $this->datastore->delete((int) $id);
                    $affected++;
                } else {
                    $status = $this->getStatusForAction($action);
                    if ($status !== null) {
                        $this->datastore->update((int) $id, ['status' => $status]);
                        $affected++;
                    }
                }
            } catch (RecordNotFoundException $e) {
                // Skip non-existent records
            } catch (DatastoreErrorException $e) {
                // Continue processing other records
            }
        }

        $this->response->setJson(['success' => true, 'affected' => $affected])->setStatus(200);

        return $this->response;
    }

    /**
     * Maps action to status value.
     *
     * @param string $action The action name
     * @return string|null The status value or null if invalid
     */
    protected function getStatusForAction(string $action): ?string
    {
        return match ($action) {
            'cancel' => 'cancelled',
            'refund' => 'refunded',
            default => null,
        };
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
