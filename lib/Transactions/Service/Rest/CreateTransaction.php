<?php

namespace Siren\Transactions\Service\Rest;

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
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Transactions\Core\Models\Adapters\TransactionAdapter;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Services\TransactionCreateService;
use Siren\Transactions\Service\Providers\TransactionsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for creating a transaction with transaction details.
 *
 * Endpoint: POST /transactions
 *
 * Request body:
 * - details: Array of transaction detail objects, each containing:
 *   - name: string (required) - Name of the detail
 *   - description: string - Description of the detail
 *   - type: string - Type identifier (e.g., 'credit', 'debit')
 *   - value: int (required) - Value in smallest currency unit
 *   - quantity: int - Quantity (default 1)
 *   - units: string - Currency code or unit type
 *   - attributes: object - Additional key-value attributes
 * - bindingId: string|int (optional) - External reference ID
 * - bindingDataType: string (optional) - External reference type
 *
 * Example:
 * POST /transactions
 * {
 *   "details": [
 *     {
 *       "name": "Manual Credit",
 *       "description": "Manual credit for collaborator",
 *       "type": "credit",
 *       "value": 5000,
 *       "quantity": 1,
 *       "units": "USD"
 *     }
 *   ]
 * }
 *
 * @see \Siren\Transactions\Core\Services\TransactionCreateService
 */
class CreateTransaction implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected TransactionsServiceConfigurationProvider $config;
    protected TransactionCreateService $createService;
    protected TransactionAdapter $adapter;
    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                 $response,
        TransactionsServiceConfigurationProvider $config,
        TransactionCreateService                 $createService,
        TransactionAdapter                       $adapter,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolver,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->response = $response;
        $this->config = $config;
        $this->createService = $createService;
        $this->adapter = $adapter;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Creates a transaction with the provided details.
     *
     * @param Request $request The HTTP request containing transaction details
     * @return Response Response with created transaction or error
     */
    public function getResponse(Request $request): Response
    {
        $details = $request->getParam('details') ?? [];
        $bindingId = $request->getParam('bindingId');
        $bindingDataType = $request->getParam('bindingDataType');

        $transaction = $this->createService->maybeCreateTransaction(
            $details,
            $bindingId,
            $bindingDataType
        );

        if ($transaction === null) {
            $this->response->setError('Failed to create transaction. Details may have been rejected by event listeners.', 400);
            return $this->response;
        }

        $result = $this->adapter->toArray($transaction);
        $this->response->setJson($result)->setStatus(201);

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
        return $this->config->getEndpointBase();
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Transaction::class),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * Returns validation rules for the CreateTransaction endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'details' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
