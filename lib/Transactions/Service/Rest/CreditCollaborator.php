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
use Siren\Collaborators\Service\Middlewares\CollaboratorAliasResolverMiddleware;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Core\Services\ManualAttributionService;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Service\Providers\TransactionsServiceConfigurationProvider;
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
 * @see \Siren\Conversions\Core\Services\ManualAttributionService::attributeTransaction
 */
class CreditCollaborator implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected TransactionsServiceConfigurationProvider $config;
    protected TransactionDatastore $transactionDatastore;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected CollaboratorAliasesDatastore $aliasDatastore;
    protected ManualAttributionService $manualAttributionService;
    protected LoggerStrategy $logger;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                 $response,
        TransactionsServiceConfigurationProvider $config,
        TransactionDatastore                     $transactionDatastore,
        CollaboratorDatastore                    $collaboratorDatastore,
        ManualAttributionService                 $manualAttributionService,
        LoggerStrategy                           $logger,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolver,
        CollaboratorAliasesDatastore             $aliasDatastore,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->response = $response;
        $this->config = $config;
        $this->transactionDatastore = $transactionDatastore;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->manualAttributionService = $manualAttributionService;
        $this->logger = $logger;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
        $this->aliasDatastore = $aliasDatastore;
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

        $affected = 0;

        foreach ($transactionIds as $transactionId) {
            try {
                $transaction = $this->transactionDatastore->find((int) $transactionId);
                $this->manualAttributionService->attributeTransaction($transaction, $collaborator, $type);
                $affected++;
            } catch (RecordNotFoundException $e) {
                // Skip non-existent transactions
            } catch (\Throwable $e) {
                // LoggerStrategy::logException() takes Exception, so \Error
                // (e.g. a TypeError from a NULL detail column) must be wrapped
                // or the logging line itself would throw.
                $this->logger->logException(
                    $e instanceof \Exception ? $e : new \Exception($e->getMessage(), (int) $e->getCode(), $e)
                );
                // Continue processing other transactions
            }
        }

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
            new CollaboratorAliasResolverMiddleware($this->aliasDatastore),
            new ValidationMiddleware($this),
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
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
            'collaboratorId' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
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
