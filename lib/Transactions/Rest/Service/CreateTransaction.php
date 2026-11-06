<?php

namespace Siren\Transactions\Rest\Service;

use Siren\Commerce\Services\CurrencyAmountService;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsText;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Transactions\Rest\Service\Services\TransactionDetailChecks;
use Siren\Core\Interfaces\RunsInUnitOfWork;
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
use Siren\Transactions\Core\Services\TransactionCompletionService;
use Siren\Transactions\Core\Exceptions\TransactionAlreadyRecorded;
use Siren\Transactions\Core\Services\TransactionCreateService;
use Siren\Transactions\Rest\Service\Providers\TransactionsServiceConfigurationProvider;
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
class CreateTransaction implements Controller, HasMiddleware, HasValidations, HasInterceptors, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected TransactionsServiceConfigurationProvider $config;
    protected TransactionCreateService $createService;
    protected TransactionCompletionService $completion;
    protected CurrencyProviderService $currencies;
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
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        TransactionCompletionService $completion,
        CurrencyProviderService $currencies
    ) {
        $this->completion = $completion;
        $this->currencies = $currencies;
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
        $details = array_map(static function (array $detail): array {
            if (is_string($detail['units'] ?? null)) {
                $detail['units'] = strtoupper(trim($detail['units']));
            }

            return $detail;
        }, $details);
        $bindingId = $request->getParam('bindingId');
        $bindingDataType = $request->getParam('bindingDataType');

        try {
            $transaction = $this->createService->maybeCreateTransaction(
                $details,
                $bindingId,
                $bindingDataType
            );
        } catch (TransactionAlreadyRecorded $e) {
            $this->response->setError('A transaction is already recorded for this binding.', 409);
            return $this->response;
        }

        if ($transaction === null) {
            $this->response->setError('Failed to create transaction. Details may have been rejected by event listeners.', 400);
            return $this->response;
        }

        // A transaction entered by hand is recorded as complete. Announce it,
        // so the transaction.completed webhook fires for it as it does for a
        // store order.
        $this->completion->complete($transaction);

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
                ->addValidation(fn() => (new IsListOf([TransactionDetailChecks::class, 'detail'], TransactionDetailChecks::MAX_DETAILS, 1))
                    // Currencies first, so each amount is then checked against a real currency's limit.
                    ->withListCheck(fn(array $details) => TransactionDetailChecks::units($details, $this->currencies->getCurrencyIdentifiers())
                        ?? TransactionDetailChecks::amounts(
                            $details,
                            fn(string $units) => (new CurrencyAmountService())->maxStored($this->currencies->resolveCurrency($units))
                        ))),
            // The id of the order in the system the sale came from, and the
            // kind of id it is. Together they are the transaction's mapping.
            'bindingId' => (new ValidationSet())
                ->addValidation(fn() => (new IsText(Mapping::EXTERNAL_ID_MAX_LENGTH, 1, true))->nullable()),
            'bindingDataType' => (new ValidationSet())
                ->addValidation(fn() => (new IsText(Mapping::EXTERNAL_TYPE_MAX_LENGTH, 1))->nullable()),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
