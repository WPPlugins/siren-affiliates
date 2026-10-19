<?php

namespace Siren\Conversions\Rest\Service;

use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Validations\Core\InOrder;
use Siren\Validations\Core\IsText;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;
use Siren\Core\Service\Interceptors\OnSuccess;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Traits\CreateController;
use Siren\Core\Service\Validations\IdsExist;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Adapters\ConversionAdapter;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Rest\Service\Providers\ConversionsServiceConfigurationProvider;
use Siren\Conversions\Service\Rest\Events\ConversionActionEvent;
use Siren\Conversions\Rest\Service\Services\ConversionFromRequestService;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for creating a new conversion.
 *
 * Endpoint: POST /conversions
 *
 * Request body:
 * - engagementId: Required integer - ID of the associated engagement
 * - type: Required string - Type of conversion (e.g., 'visit', 'conversion')
 * - status: Required string - Status of conversion ('pending', 'approved', 'rejected')
 * - transactionId: Optional integer - ID of associated transaction
 * - obligationId: Optional integer - ID of associated obligation
 *
 * Examples:
 * POST /conversions
 * {
 *   "engagementId": 1,
 *   "type": "conversion",
 *   "status": "pending"
 * }
 */
class CreateNewConversion implements Controller, HasValidations, HasMiddleware, HasInterceptors, RunsInUnitOfWork
{
    use CreateController;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected ConversionsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ConversionFromRequestService $conversionFromRequestService;
    protected EventStrategy $event;
    protected EngagementDatastore $engagementDatastore;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected TransactionDatastore $transactions;
    protected ObligationDatastore $obligations;

    public function __construct(
        Response                                $response,
        ConversionsServiceConfigurationProvider $config,
        ConversionDatastore                     $datastore,
        ConversionAdapter                       $adapter,
        LoggerStrategy                          $logger,
        ConversionFromRequestService            $conversionFromRequestService,
        CurrentContextResolverStrategy          $currentContextResolverStrategy,
        EventStrategy                           $eventStrategy,
        AuthPolicyEvaluatorService              $authPolicyEvaluatorService,
        EngagementDatastore                     $engagementDatastore,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        TransactionDatastore $transactions,
        ObligationDatastore $obligations
    ) {
        $this->references = $references;
        $this->transactions = $transactions;
        $this->obligations = $obligations;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->engagementDatastore = $engagementDatastore;
        $this->event = $eventStrategy;
        $this->conversionFromRequestService = $conversionFromRequestService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $datastore;
        $this->adapter = $adapter;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        return [
            'engagementId' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new InOrder(
                    new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER),
                    new IdsExist($this->engagementDatastore, $this->logger)
                )),
            'type' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(Conversion::TYPE_LENGTH, 1)),
            'status' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsOneOf(['pending', 'approved', 'rejected', 'expired'])),
            'transactionId' => (new ValidationSet())
                ->addValidation(fn() => (new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER))->nullable()),
            'obligationId' => (new ValidationSet())
                ->addValidation(fn() => (new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER))->nullable()),
        ];
    }

    /** @inheritDoc */
    protected function buildAttributes(Request $request): array
    {
        return $this->conversionFromRequestService->getConversionAttributes($request);
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase();
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Conversion::class),
            new ValidationMiddleware($this),
            // Every record this request names must exist in the caller's scope.
            $this->references->forSubject(Conversion::class, [
                'engagementId' => $this->engagementDatastore,
                'transactionId' => $this->transactions,
                'obligationId' => $this->obligations,
            ], ['engagementId']),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            // Listeners of the action event write the record's related rows, so it
            // is only broadcast when the record itself was saved.
            new OnSuccess(new EventInterceptor(fn() => new ConversionActionEvent(ActionTypes::Create, $request, $response), $this->event)), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
